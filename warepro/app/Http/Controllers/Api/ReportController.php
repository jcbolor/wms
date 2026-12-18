<?php

namespace App\Http\Controllers\Api;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\PackageStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\ReservationStatus;
use App\Enums\StockTransactionType;
use App\Http\Controllers\Controller;
use App\Models\CycleCountLine;
use App\Models\PackageItem;
use App\Models\ReceiptLine;
use App\Models\StockBalance;
use App\Models\StockLedgerEntry;
use App\Models\StockReservation;
use App\Support\Exports\ArrayExport;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pilot reports, each viewable as a paged table or exported to Excel with `export=1`.
 */
class ReportController extends Controller
{
    public function __construct(private CostService $costs) {}

    /**
     * Stock on hand at real locations, per SKU (with what can still be promised) or per bin.
     */
    public function stockOnHand(Request $request): JsonResponse|BinaryFileResponse
    {
        $this->authorizeReport($request);

        $filters = $request->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', Rule::in(['sku', 'bin'])],
        ]);
        $showCosts = $request->user()->can(Permission::CostsView->value);
        $byBin = ($filters['group'] ?? 'sku') === 'bin';

        $balances = StockBalance::query()
            ->where('is_virtual', false)
            ->where('quantity', '>', 0)
            ->when($filters['warehouse_id'] ?? null, fn ($query, int $id) => $query->where('warehouse_id', $id))
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $term = '%'.addcslashes($search, '\\%_').'%';
                $query->whereHas('sku', fn ($query) => $query->whereLike('code', $term)->orWhereHas('product', fn ($query) => $query->whereLike('name', $term)));
            })
            ->with(['sku.product', 'sku.baseUnit', 'location', 'lot'])
            ->get();

        if ($byBin) {
            $rows = $balances->sortBy([fn ($a, $b) => strcmp($a->location->code, $b->location->code), fn ($a, $b) => strcmp($a->sku->code, $b->sku->code)])
                ->map(fn (StockBalance $balance) => [
                    'location' => $balance->location->code,
                    'sku' => $balance->sku->code,
                    'description' => $balance->sku->description(),
                    'lot' => $balance->lot?->lot_no,
                    'status' => $balance->stock_status->label(),
                    'quantity' => Qty::format($balance->quantity),
                    'unit' => $balance->sku->baseUnit->code,
                    ...($showCosts ? ['value' => $this->costs->valueOf($balance->sku_id, (string) $balance->quantity)] : []),
                ])->values();
            $headings = ['Location', 'SKU', 'Description', 'Lot', 'Status', 'Quantity', 'Unit', ...($showCosts ? ['Value'] : [])];
        } else {
            $reserved = StockReservation::query()->whereIn('status', ReservationStatus::open())
                ->when($filters['warehouse_id'] ?? null, fn ($query, int $id) => $query->where('warehouse_id', $id))
                ->selectRaw('sku_id, SUM(quantity) as total')->groupBy('sku_id')->pluck('total', 'sku_id');

            $rows = $balances->groupBy('sku_id')->map(function (Collection $group) use ($reserved, $showCosts) {
                $sku = $group->first()->sku;
                $sum = fn (string $status) => $group->where('stock_status.value', $status)->reduce(fn ($total, $balance) => bcadd($total, Qty::of($balance->quantity), 4), '0');
                $onHand = $group->reduce(fn ($total, $balance) => bcadd($total, Qty::of($balance->quantity), 4), '0');
                $available = $sum('available');

                return [
                    'sku' => $sku->code,
                    'description' => $sku->description(),
                    'unit' => $sku->baseUnit->code,
                    'on_hand' => Qty::format($onHand),
                    'available' => Qty::format($available),
                    'allocated' => Qty::format(Qty::of($reserved[$sku->id] ?? 0)),
                    'can_promise' => Qty::format(bcsub($available, Qty::of($reserved[$sku->id] ?? 0), 4)),
                    'quarantine' => Qty::format($sum('quarantine')),
                    'damaged' => Qty::format($sum('damaged')),
                    ...($showCosts ? ['value' => $this->costs->valueOf($sku->id, $onHand)] : []),
                ];
            })->sortBy('sku')->values();
            $headings = ['SKU', 'Description', 'Unit', 'On hand', 'Available', 'Allocated', 'Can promise', 'Quarantine', 'Damaged', ...($showCosts ? ['Value'] : [])];
        }

        return $this->respond($request, $rows, $headings, 'stock-on-hand');
    }

    /**
     * Every posted stock line, newest first: the movement history.
     */
    public function movements(Request $request): JsonResponse|BinaryFileResponse
    {
        $this->authorizeReport($request);

        $filters = $request->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'sku_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(StockTransactionType::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $entries = StockLedgerEntry::query()
            ->with(['transaction.poster', 'location', 'sku', 'lot'])
            ->whereHas('location', fn ($query) => $query->whereNotIn('kind', LocationKind::virtual()))
            ->when($filters['warehouse_id'] ?? null, fn ($query, int $id) => $query->whereHas('transaction', fn ($query) => $query->where('warehouse_id', $id)))
            ->when($filters['sku_id'] ?? null, fn ($query, int $id) => $query->where('sku_id', $id))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->whereHas('transaction', fn ($query) => $query->where('type', $type)))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where('posted_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where('posted_at', '<', now()->parse($to)->addDay()->startOfDay()))
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit($request->boolean('export') ? 50000 : 2000)
            ->get();

        $rows = $entries->map(fn (StockLedgerEntry $entry) => [
            'posted_at' => $entry->posted_at->toIso8601String(),
            'type' => $entry->transaction->type->label(),
            'location' => $entry->location->code,
            'sku' => $entry->sku->code,
            'lot' => $entry->lot?->lot_no,
            'status' => $entry->stock_status->label(),
            'quantity' => Qty::format($entry->quantity),
            'by' => $entry->transaction->poster?->name,
            'note' => $entry->transaction->note,
        ]);

        return $this->respond($request, $rows, ['Posted', 'Type', 'Location', 'SKU', 'Lot', 'Status', 'Quantity', 'By', 'Note'], 'stock-movements');
    }

    /**
     * Every recorded difference: receiving counts and rejects, cycle count variances, delivery shortfalls.
     */
    public function discrepancies(Request $request): JsonResponse|BinaryFileResponse
    {
        $this->authorizeReport($request);

        $receiving = ReceiptLine::query()
            ->with(['receipt', 'sku'])
            ->whereHas('receipt', fn ($query) => $query->whereIn('status', [ReceiptStatus::Discrepancy, ReceiptStatus::Completed]))
            ->get()
            ->filter(fn ($line) => ($line->checked_quantity !== null && bccomp(Qty::of($line->checked_quantity), Qty::of($line->received_quantity), 4) !== 0)
                || bccomp(Qty::of($line->rejected_quantity), '0', 4) > 0
                || ($line->expected_quantity !== null && bccomp($line->finalQuantity(), Qty::of($line->expected_quantity), 4) !== 0))
            ->map(fn ($line) => [
                'date' => $line->receipt->updated_at->toIso8601String(),
                'kind' => 'Receiving',
                'document' => $line->receipt->receipt_no,
                'sku' => $line->sku->code,
                'expected' => Qty::format($line->expected_quantity ?? $line->received_quantity),
                'actual' => Qty::format($line->finalQuantity()),
                'difference' => Qty::format(bcsub($line->finalQuantity(), Qty::of($line->expected_quantity ?? $line->received_quantity), 4)),
                'note' => $line->reject_reason ? 'Rejected '.Qty::format($line->rejected_quantity).': '.$line->reject_reason : null,
            ]);

        $counts = CycleCountLine::query()
            ->with(['sku', 'location', 'cycleCount'])
            ->whereHas('cycleCount', fn ($query) => $query->whereIn('status', [CycleCountStatus::PendingApproval, CycleCountStatus::Posted]))
            ->get()
            ->filter(fn ($line) => bccomp($line->variance(), '0', 4) !== 0)
            ->map(fn ($line) => [
                'date' => $line->updated_at->toIso8601String(),
                'kind' => 'Cycle count',
                'document' => $line->cycleCount?->count_no,
                'sku' => $line->sku->code,
                'expected' => Qty::format($line->system_quantity),
                'actual' => Qty::format($line->finalQuantity()),
                'difference' => Qty::format($line->variance()),
                'note' => "Bin {$line->location->code}",
            ]);

        $deliveries = PackageItem::query()
            ->with(['sku', 'package.stockRequest.store'])
            ->whereHas('package', fn ($query) => $query->where('status', PackageStatus::Delivered))
            ->get()
            ->filter(fn ($item) => bccomp(Qty::of($item->received_quantity), Qty::of($item->quantity), 4) !== 0)
            ->map(fn ($item) => [
                'date' => $item->package->received_at?->toIso8601String(),
                'kind' => 'Delivery',
                'document' => $item->package->package_no,
                'sku' => $item->sku->code,
                'expected' => Qty::format($item->quantity),
                'actual' => Qty::format($item->received_quantity),
                'difference' => Qty::format(bcsub(Qty::of($item->received_quantity), Qty::of($item->quantity), 4)),
                'note' => trim($item->package->stockRequest->store->name.' '.($item->package->receive_note ? '· '.$item->package->receive_note : '')),
            ]);

        $rows = $receiving->concat($counts)->concat($deliveries)->sortByDesc('date')->values();

        return $this->respond($request, $rows, ['Date', 'Kind', 'Document', 'SKU', 'Expected', 'Actual', 'Difference', 'Note'], 'discrepancies');
    }

    private function authorizeReport(Request $request): void
    {
        abort_unless(Gate::any([Permission::ReportsView->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);
        abort_if($request->boolean('export') && ! $request->user()->can(Permission::ReportsExport->value), Response::HTTP_FORBIDDEN);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  list<string>  $headings
     */
    private function respond(Request $request, Collection $rows, array $headings, string $name): JsonResponse|BinaryFileResponse
    {
        if ($request->boolean('export')) {
            return Excel::download(new ArrayExport($headings, $rows->map(fn ($row) => array_values($row))->all()), "warepro-{$name}-".now()->format('Ymd-His').'.xlsx');
        }

        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(500, max(10, (int) $request->input('per_page', 50)));
        $paginator = new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page);

        return response()->json(['data' => $paginator->items(), 'meta' => ['total' => $paginator->total()]]);
    }
}
