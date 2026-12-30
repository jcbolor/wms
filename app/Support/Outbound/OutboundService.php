<?php

namespace App\Support\Outbound;

use App\Enums\ApprovalStatus;
use App\Enums\LocationKind;
use App\Enums\PackageStatus;
use App\Enums\RequestStatus;
use App\Enums\ReservationStatus;
use App\Enums\StockRequestStatus;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\Customer;
use App\Models\DeliveryShortfall;
use App\Models\Dispatch;
use App\Models\DocumentSequence;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockRequestLine;
use App\Models\StockReservation;
use App\Models\User;
use App\Notifications\StockRequestDispatched;
use App\Support\Stock\AvailableStock;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Outbound: allocate an approved request to bins, pick, pack and verify, dispatch, confirm delivery.
 */
class OutboundService
{
    public function __construct(
        private StockPoster $poster,
        private AvailableStock $available,
    ) {}

    /**
     * Assign each line to specific bins, oldest stock first (or earliest expiry first, per the
     * customer's setting). What can't be found is left short and shown on the request.
     * When nothing at all can be found, the request waits for stock.
     */
    public function allocate(StockRequest $request): StockRequest
    {
        return DB::transaction(function () use ($request): StockRequest {
            $this->lock($request);

            // Someone else allocated, cancelled or rejected it while this call waited its turn.
            if (! in_array($request->status, [StockRequestStatus::PendingApproval, StockRequestStatus::Backordered], true)) {
                return $request;
            }

            $strategy = Customer::query()->findOrFail($request->customer_id)->setting('allocation_strategy');

            foreach ($request->lines as $line) {
                $remaining = Qty::of($line->quantity);

                $candidates = StockBalance::query()
                    ->select('stock_balances.*')
                    ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
                    ->leftJoin('lots', 'lots.id', '=', 'stock_balances.lot_id')
                    ->where('stock_balances.warehouse_id', $request->warehouse_id)
                    ->where('stock_balances.sku_id', $line->sku_id)
                    ->where('stock_balances.stock_status', StockStatus::Available)
                    ->where('stock_balances.quantity', '>', 0)
                    ->where('locations.kind', LocationKind::Bin)
                    ->where('locations.is_active', true)
                    ->when($strategy === 'fefo', fn ($query) => $query->orderByRaw('lots.expiry_date IS NULL')->orderBy('lots.expiry_date'))
                    ->orderBy('stock_balances.stocked_at')
                    ->orderBy('stock_balances.id')
                    ->lockForUpdate()
                    ->get();

                foreach ($candidates as $balance) {
                    if (bccomp($remaining, '0', 4) <= 0) {
                        break;
                    }

                    $free = $this->available->atLocation($balance->location_id, $line->sku_id, $balance->lot_id ?: null, current: true);
                    $take = bccomp($free, $remaining, 4) < 0 ? $free : $remaining;
                    if (bccomp($take, '0', 4) <= 0) {
                        continue;
                    }

                    $line->reservations()->create([
                        'warehouse_id' => $request->warehouse_id,
                        'sku_id' => $line->sku_id,
                        'lot_id' => $balance->lot_id ?: null,
                        'location_id' => $balance->location_id,
                        'quantity' => $take,
                        'status' => ReservationStatus::Allocated,
                    ]);
                    $remaining = bcsub($remaining, $take, 4);
                }

                $line->update(['allocated_quantity' => bcsub(Qty::of($line->quantity), $remaining, 4)]);
            }

            $anything = $request->lines->contains(fn (StockRequestLine $line) => bccomp(Qty::of($line->allocated_quantity), '0', 4) > 0);

            $request->forceFill($anything
                ? ['status' => StockRequestStatus::Allocated, 'allocated_at' => now()]
                : ['status' => StockRequestStatus::Backordered, 'allocated_at' => null])->save();

            return $request;
        });
    }

    /**
     * Confirm one pick: the bin and the item were scanned and the quantity taken to the packing area.
     * Picking less than allocated with `short` releases the rest of that allocation.
     *
     * @throws ValidationException
     */
    public function pick(StockRequest $request, StockReservation $allocation, User $user, int $scannedLocationId, int $scannedSkuId, string $quantity, bool $short, string $idempotencyKey): StockRequest
    {
        $quantity = Qty::of($quantity);

        return DB::transaction(function () use ($request, $allocation, $scannedLocationId, $scannedSkuId, $quantity, $short, $idempotencyKey): StockRequest {
            // Everything is checked under the lock, against the pick as it is now: a second
            // person confirming the same pick waits here, then finds it is no longer open.
            $this->lock($request);
            $this->assertStatus($request, [StockRequestStatus::Allocated, StockRequestStatus::Picking]);
            $allocation->refresh();

            if ($allocation->status !== ReservationStatus::Allocated || $allocation->reservable?->stock_request_id !== $request->id) {
                throw ValidationException::withMessages(['allocation' => 'This pick is no longer open.']);
            }
            if ($scannedLocationId !== $allocation->location_id) {
                throw ValidationException::withMessages(['location' => "Wrong bin: pick from {$allocation->location->code}."]);
            }
            if ($scannedSkuId !== $allocation->sku_id) {
                throw ValidationException::withMessages(['sku' => "Wrong item: pick {$allocation->sku->code}."]);
            }
            if (bccomp($quantity, Qty::of($allocation->quantity), 4) > 0) {
                throw ValidationException::withMessages(['quantity' => 'More than this pick asks for: '.Qty::format($allocation->quantity).'.']);
            }

            $line = $allocation->reservable;

            if (bccomp($quantity, '0', 4) > 0) {
                $staging = $request->warehouse->locationOfKind(LocationKind::Staging);
                $in = new LedgerLine($staging, $allocation->sku_id, $quantity, StockStatus::Available, $allocation->lot_id);
                $this->poster->post(StockTransactionType::Pick, $request->warehouse, [$in, $in->opposite($allocation->location)], $idempotencyKey, $request);

                $line->update(['picked_quantity' => bcadd(Qty::of($line->picked_quantity), $quantity, 4)]);
            }

            $left = bcsub(Qty::of($allocation->quantity), $quantity, 4);

            if (bccomp($left, '0', 4) === 0 || $short) {
                // Done with this pick; anything not found is released.
                if (bccomp($quantity, '0', 4) > 0) {
                    $allocation->update(['quantity' => $quantity, 'status' => ReservationStatus::Consumed]);
                } else {
                    $allocation->update(['status' => ReservationStatus::Released]);
                }
                if (bccomp($left, '0', 4) > 0) {
                    $line->update(['allocated_quantity' => bcsub(Qty::of($line->allocated_quantity), $left, 4)]);
                }
            } else {
                // Partly picked: the picked part is consumed, the rest stays allocated.
                $allocation->update(['quantity' => $left]);
                $line->reservations()->create([
                    ...$allocation->only(['warehouse_id', 'sku_id', 'lot_id', 'location_id']),
                    'quantity' => $quantity,
                    'status' => ReservationStatus::Consumed,
                ]);
            }

            $open = StockReservation::query()
                ->where('reservable_type', $line->getMorphClass())
                ->whereIn('reservable_id', $request->lines()->pluck('id'))
                ->where('status', ReservationStatus::Allocated)
                ->exists();

            $request->forceFill($open
                ? ['status' => StockRequestStatus::Picking]
                : ['status' => StockRequestStatus::Picked, 'picked_at' => now()])->save();

            return $request;
        });
    }

    /**
     * Seal a package with picked items.
     *
     * @param  list<array{sku_id: int, quantity: numeric-string}>  $items
     *
     * @throws ValidationException
     */
    public function pack(StockRequest $request, User $user, array $items): Package
    {
        return DB::transaction(function () use ($request, $user, $items): Package {
            $this->lock($request);
            $this->assertStatus($request, [StockRequestStatus::Picked]);

            foreach ($items as $index => $item) {
                $line = $request->lines->firstWhere('sku_id', $item['sku_id'])
                    ?? throw ValidationException::withMessages(["items.{$index}.sku_id" => 'This item is not on the request.']);
                $packed = bcadd(Qty::of($line->packed_quantity), Qty::of($item['quantity']), 4);
                if (bccomp($packed, Qty::of($line->picked_quantity), 4) > 0) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => 'More than was picked.']);
                }
                $line->update(['packed_quantity' => $packed]);
            }

            $verificationRequired = (bool) Customer::query()->findOrFail($request->customer_id)->setting('require_pack_verification');

            $package = $request->packages()->create([
                'package_no' => DocumentSequence::next('package'),
                'status' => $verificationRequired ? PackageStatus::Sealed : PackageStatus::Verified,
                'packed_by' => $user->id,
            ]);
            $package->items()->createMany(array_map(fn (array $item) => ['sku_id' => $item['sku_id'], 'quantity' => Qty::of($item['quantity'])], $items));

            $this->markPackedIfDone($request);

            return $package;
        });
    }

    /**
     * Open a package that has not been verified, returning its items to "picked".
     *
     * @throws ValidationException
     */
    public function unpack(Package $package): void
    {
        DB::transaction(function () use ($package): void {
            $request = $package->stockRequest()->firstOrFail();
            $this->lock($request);
            $package->refresh();

            if ($package->status !== PackageStatus::Sealed) {
                throw ValidationException::withMessages(['package' => 'Only a package waiting for verification can be opened.']);
            }

            foreach ($package->items as $item) {
                $line = $request->lines->firstWhere('sku_id', $item->sku_id);
                $line->update(['packed_quantity' => bcsub(Qty::of($line->packed_quantity), Qty::of($item->quantity), 4)]);
            }
            $package->items()->delete();
            $package->delete();
        });
    }

    /**
     * The independent check of a package: a second person counts its contents blind.
     *
     * @param  array<int, numeric-string>  $counted  keyed by SKU id
     *
     * @throws ValidationException
     */
    public function verify(Package $package, User $user, array $counted): Package
    {
        return DB::transaction(function () use ($package, $user, $counted): Package {
            $request = $package->stockRequest()->firstOrFail();
            $this->lock($request);
            $package->refresh();

            if ($package->status !== PackageStatus::Sealed) {
                throw ValidationException::withMessages(['package' => 'This package is not waiting for verification.']);
            }
            if ($package->packed_by === $user->id) {
                throw ValidationException::withMessages(['package' => 'Packing must be verified by someone other than the packer.']);
            }

            $expected = $package->items->groupBy('sku_id')->map(fn ($items) => $items->reduce(fn ($sum, $item) => bcadd($sum, Qty::of($item->quantity), 4), '0'));
            $matches = $expected->count() === count(array_filter($counted, fn ($quantity) => bccomp(Qty::of($quantity), '0', 4) > 0))
                && $expected->every(fn ($quantity, $skuId) => bccomp($quantity, Qty::of($counted[$skuId] ?? '0'), 4) === 0);

            if (! $matches) {
                throw ValidationException::withMessages(['package' => 'The counts do not match what was packed. Open the package and repack it.']);
            }

            $package->forceFill(['status' => PackageStatus::Verified, 'verified_by' => $user->id, 'verified_at' => now()])->save();
            $this->markPackedIfDone($request);

            return $package;
        });
    }

    /**
     * Release the request: everything picked for it leaves the packing area.
     *
     * @param  array{driver_name: string, vehicle_plate: string, helper_name?: string|null}  $details
     *
     * @throws ValidationException
     */
    public function dispatch(StockRequest $request, User $user, array $details): Dispatch
    {
        return DB::transaction(function () use ($request, $user, $details): Dispatch {
            $this->lock($request);
            $this->assertStatus($request, [StockRequestStatus::Packed]);

            $staging = $request->warehouse->locationOfKind(LocationKind::Staging);
            $dispatched = $request->warehouse->locationOfKind(LocationKind::Dispatched);

            $picked = StockReservation::query()
                ->where('reservable_type', (new StockRequestLine)->getMorphClass())
                ->whereIn('reservable_id', $request->lines()->pluck('id'))
                ->where('status', ReservationStatus::Consumed)
                ->get()
                ->groupBy(fn (StockReservation $reservation) => $reservation->sku_id.':'.($reservation->lot_id ?? 0));

            $lines = [];
            foreach ($picked as $group) {
                $quantity = $group->reduce(fn ($sum, $reservation) => bcadd($sum, Qty::of($reservation->quantity), 4), '0');
                $out = new LedgerLine($dispatched, $group->first()->sku_id, $quantity, StockStatus::Available, $group->first()->lot_id);
                $lines[] = $out;
                $lines[] = $out->opposite($staging);
            }

            if ($lines !== []) {
                $this->poster->post(StockTransactionType::Dispatch, $request->warehouse, $lines, "dispatch-{$request->id}", $request);
            }

            $dispatch = $request->dispatch()->create([
                ...$details,
                'dispatch_no' => DocumentSequence::next('dispatch'),
                'dispatched_by' => $user->id,
                'dispatched_at' => now(),
            ]);
            $request->packages()->update(['status' => PackageStatus::Dispatched]);
            $request->forceFill(['status' => StockRequestStatus::Dispatched, 'dispatched_at' => now()])->save();

            $customer = Customer::query()->findOrFail($request->customer_id);
            if ($customer->setting('create_backorders')) {
                $this->createBackorder($request);
            }

            $requester = $request->requester;
            if ($requester?->is_active && $requester->isNot($user)) {
                $requester->notify(new StockRequestDispatched(
                    $request->id,
                    $request->request_no,
                    $request->store->name,
                    $dispatch->dispatch_no,
                    $dispatch->driver_name,
                    $dispatch->vehicle_plate,
                    $request->packages()->count(),
                ));
            }

            return $dispatch;
        });
    }

    /**
     * Proof of delivery for one package: what the store actually received.
     *
     * @param  array<int, numeric-string>  $received  keyed by package item id
     *
     * @throws ValidationException
     */
    public function receive(Package $package, User $user, array $received, ?string $note): Package
    {
        return DB::transaction(function () use ($package, $user, $received, $note): Package {
            $request = $package->stockRequest()->firstOrFail();
            $this->lock($request);
            $package->refresh();

            if ($package->status !== PackageStatus::Dispatched) {
                throw ValidationException::withMessages(['package' => 'This package is not on its way.']);
            }

            foreach ($package->items as $item) {
                $item->update(['received_quantity' => $received[$item->id] ?? throw ValidationException::withMessages(['items' => 'Confirm every item in the package.'])]);
            }
            $package->forceFill(['status' => PackageStatus::Delivered, 'received_by' => $user->id, 'received_at' => now(), 'receive_note' => $note])->save();

            if (! $request->packages()->where('status', '!=', PackageStatus::Delivered)->exists()) {
                $request->forceFill(['status' => StockRequestStatus::Delivered, 'delivered_at' => now()])->save();
            }

            return $package;
        });
    }

    /**
     * Cancel before anything is picked: allocations are released.
     *
     * @throws ValidationException
     */
    public function cancel(StockRequest $request): StockRequest
    {
        return DB::transaction(function () use ($request): StockRequest {
            $this->lock($request);
            $this->assertStatus($request, [StockRequestStatus::PendingApproval, StockRequestStatus::Backordered, StockRequestStatus::Allocated]);

            StockReservation::query()
                ->where('reservable_type', (new StockRequestLine)->getMorphClass())
                ->whereIn('reservable_id', $request->lines()->pluck('id'))
                ->where('status', ReservationStatus::Allocated)
                ->update(['status' => ReservationStatus::Released]);
            $request->approvalRequest?->update(['status' => ApprovalStatus::Cancelled]);
            $request->update(['status' => StockRequestStatus::Cancelled]);

            return $request;
        });
    }

    /**
     * Try again to allocate requests waiting for stock, oldest first, after stock arrived in bins.
     *
     * @param  list<int>  $skuIds
     */
    public function fillBackorders(int $warehouseId, array $skuIds): void
    {
        StockRequest::query()
            ->where('warehouse_id', $warehouseId)
            ->where('status', StockRequestStatus::Backordered)
            ->whereHas('lines', fn ($query) => $query->whereIn('sku_id', $skuIds))
            // By id, not by page: allocating a request takes it out of this list, and paging
            // through a shrinking list would skip the requests that slide into the gap.
            ->eachById(fn (StockRequest $request) => $this->allocate($request));
    }

    /**
     * Carry what a dispatched request did not ship to a new request. The quantities were already
     * approved on the original, so the backorder goes straight to allocation.
     */
    private function createBackorder(StockRequest $request): void
    {
        $missing = $request->lines()->get()
            ->map(fn (StockRequestLine $line) => ['sku_id' => $line->sku_id, 'quantity' => bcsub(Qty::of($line->quantity), Qty::of($line->picked_quantity), 4)])
            ->filter(fn (array $line) => bccomp($line['quantity'], '0', 4) > 0)
            ->values();

        if ($missing->isNotEmpty()) {
            $this->openBackorder($request, $missing, "Backorder of {$request->request_no}");
        }
    }

    /**
     * A follow-up request for stock the original one still owes. It was approved on the
     * original, so it goes straight to allocation (or waits for stock).
     *
     * @param  Collection<int, array{sku_id: int, quantity: numeric-string}>  $lines
     */
    private function openBackorder(StockRequest $request, Collection $lines, string $notes): StockRequest
    {
        $backorder = StockRequest::create([
            'warehouse_id' => $request->warehouse_id,
            'store_id' => $request->store_id,
            'backorder_of_id' => $request->id,
            'request_no' => DocumentSequence::next('stock_request'),
            'status' => StockRequestStatus::Backordered,
            'requested_by' => $request->requested_by,
            'needed_by' => $request->needed_by,
            'notes' => $notes,
        ]);
        $backorder->lines()->createMany($lines->all());

        $this->allocate($backorder);

        return $backorder;
    }

    /**
     * Ask to settle every short line the store reported on this request that is not settled yet.
     * The caller submits the result for approval.
     *
     * @throws ValidationException
     */
    public function raiseShortfall(StockRequest $request, User $user, bool $resend, ?string $note): DeliveryShortfall
    {
        $items = PackageItem::query()
            ->whereIn('package_id', $request->packages()->select('id'))
            ->whereNotNull('received_quantity')
            ->whereColumn('received_quantity', '<', 'quantity')
            ->whereNull('delivery_shortfall_id')
            ->lockForUpdate()
            ->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['shortfall' => 'Nothing on this request is waiting to be settled.']);
        }

        $shortfall = DeliveryShortfall::create([
            'stock_request_id' => $request->id,
            'resend' => $resend,
            'note' => $note,
            'status' => RequestStatus::PendingApproval,
            'requested_by' => $user->id,
        ]);
        PackageItem::query()->whereKey($items->modelKeys())->update(['delivery_shortfall_id' => $shortfall->id]);

        return $shortfall->load('items');
    }

    /**
     * Once approved: post the missing units as lost (from "dispatched" to adjustments), and
     * send them again when asked.
     */
    public function settleShortfall(DeliveryShortfall $shortfall): void
    {
        $shortfall->loadMissing(['items', 'stockRequest.warehouse', 'stockRequest.lines']);
        $request = $shortfall->stockRequest;
        $dispatched = $request->warehouse->locationOfKind(LocationKind::Dispatched);
        $adjustments = $request->warehouse->locationOfKind(LocationKind::Adjustment);

        $missingBySku = $shortfall->items
            ->groupBy('sku_id')
            ->map(fn ($items) => $items->reduce(fn (string $sum, PackageItem $item) => bcadd($sum, DeliveryShortfall::missingOf($item), 4), '0'));

        // Packages do not record lots, so the lost units are taken from the lots that were
        // picked for the request, in pick order.
        $pickedLots = StockReservation::query()
            ->where('reservable_type', (new StockRequestLine)->getMorphClass())
            ->whereIn('reservable_id', $request->lines->modelKeys())
            ->where('status', ReservationStatus::Consumed)
            ->orderBy('id')
            ->get()
            ->groupBy('sku_id');

        $lines = [];
        foreach ($missingBySku as $skuId => $missing) {
            foreach ($pickedLots->get($skuId, collect())->groupBy(fn ($pick) => $pick->lot_id ?? 0) as $picks) {
                $picked = $picks->reduce(fn (string $sum, $pick) => bcadd($sum, Qty::of($pick->quantity), 4), '0');
                $take = bccomp($missing, $picked, 4) < 0 ? $missing : $picked;
                if (bccomp($take, '0', 4) <= 0) {
                    continue;
                }
                $lost = new LedgerLine($adjustments, $skuId, $take, StockStatus::Available, $picks->first()->lot_id);
                $lines[] = $lost;
                $lines[] = $lost->opposite($dispatched);
                $missing = bcsub($missing, $take, 4);
            }
        }

        if ($lines !== []) {
            $this->poster->post(StockTransactionType::Adjustment, $request->warehouse, $lines, "shortfall-{$shortfall->id}", $shortfall, "Not received by {$request->request_no}'s store");
        }

        $resend = $shortfall->resend
            ? $this->openBackorder($request, $missingBySku->map(fn (string $quantity, int $skuId) => ['sku_id' => $skuId, 'quantity' => $quantity])->values(), "Sent again: not received on {$request->request_no}")
            : null;

        $shortfall->forceFill(['status' => RequestStatus::Completed, 'posted_at' => now(), 'resend_request_id' => $resend?->id])->save();
    }

    /**
     * Lock the request for the rest of the database transaction and read it again with its lines,
     * so two people acting on the same request take turns and the second sees what the first did.
     */
    private function lock(StockRequest $request): void
    {
        $locked = StockRequest::query()->lockForUpdate()->findOrFail($request->getKey());

        $request->setRawAttributes($locked->getAttributes(), true);
        $request->load('lines');
    }

    private function markPackedIfDone(StockRequest $request): void
    {
        $request->load('lines');
        $allPacked = $request->lines->every(fn ($line) => bccomp(Qty::of($line->packed_quantity), Qty::of($line->picked_quantity), 4) === 0);
        $allVerified = ! $request->packages()->where('status', PackageStatus::Sealed)->exists();

        if ($allPacked && $allVerified && $request->packages()->exists()) {
            $request->forceFill(['status' => StockRequestStatus::Packed, 'packed_at' => now()])->save();
        }
    }

    /**
     * @param  list<StockRequestStatus>  $allowed
     *
     * @throws ValidationException
     */
    private function assertStatus(StockRequest $request, array $allowed): void
    {
        if (! in_array($request->status, $allowed, true)) {
            throw ValidationException::withMessages(['request' => "This request is {$request->status->label()}."]);
        }
    }
}
