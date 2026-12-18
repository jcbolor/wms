<?php

namespace App\Http\Controllers\Api\Inbound;

use App\Enums\LocationKind;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Moving received stock from the dock into bins, confirmed by scanning the bin.
 */
class PutawayController extends Controller
{
    /**
     * Stock waiting on the warehouse's dock, available and in quarantine.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('customer_id', app(CurrentCustomer::class)->id())],
        ]);

        $balances = StockBalance::query()
            ->where('warehouse_id', $data['warehouse_id'])
            ->whereHas('location', fn ($query) => $query->where('kind', LocationKind::Dock))
            ->where('quantity', '>', 0)
            ->with(['location', 'sku.product', 'sku.baseUnit', 'lot'])
            ->orderBy('stocked_at')
            ->get();

        return response()->json(['data' => $balances->map(fn (StockBalance $balance) => [
            'location_id' => $balance->location_id,
            'location_code' => $balance->location->code,
            'sku_id' => $balance->sku_id,
            'sku_code' => $balance->sku->code,
            'sku_description' => $balance->sku->description(),
            'unit' => $balance->sku->baseUnit->code,
            'lot_id' => $balance->lot_id ?: null,
            'lot_no' => $balance->lot?->lot_no,
            'status' => $balance->stock_status->value,
            'status_label' => $balance->stock_status->label(),
            'quantity' => $balance->quantity,
            'waiting_since' => $balance->stocked_at?->toIso8601String(),
        ])->values()]);
    }

    /**
     * Confirm a put-away: the bin was scanned and the quantity placed in it.
     *
     * @throws ValidationException
     */
    public function store(Request $request, StockPoster $poster): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'from_location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('customer_id', $customerId)],
            'to_location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('customer_id', $customerId)],
            'sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lot_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        $from = Location::query()->findOrFail($data['from_location_id']);
        $to = Location::query()->findOrFail($data['to_location_id']);

        if ($from->kind !== LocationKind::Dock) {
            throw ValidationException::withMessages(['from_location_id' => 'Put-away starts from the receiving dock.']);
        }
        if ($to->kind !== LocationKind::Bin || ! $to->is_active || $to->warehouse_id !== $from->warehouse_id) {
            throw ValidationException::withMessages(['to_location_id' => "{$to->code} is not an active bin in this warehouse."]);
        }

        $in = new LedgerLine($to, $data['sku_id'], Qty::of($data['quantity']), StockStatus::Available, $data['lot_id'] ?? null);

        $transaction = $poster->post(
            StockTransactionType::Putaway,
            Warehouse::query()->findOrFail($from->warehouse_id),
            [$in, $in->opposite($from)],
            $data['idempotency_key'],
        );

        return response()->json(['data' => ['transaction_id' => $transaction->id]], 201);
    }
}
