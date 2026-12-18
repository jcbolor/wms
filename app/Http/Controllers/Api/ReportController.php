<?php

namespace App\Http\Controllers\Api;

use App\Enums\CycleCountStatus;
use App\Enums\LocationKind;
use App\Enums\PackageStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\ReservationStatus;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Http\Controllers\Controller;
use App\Models\CycleCountLine;
use App\Models\PackageItem;
use App\Models\Product;
use App\Models\ReceiptLine;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockLedgerEntry;
use App\Models\StockReservation;
use App\Models\StockTransaction;
use App\Support\Exports\ArrayExport;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pilot reports, each viewable as a paged table or exported to Excel with `export=1`.
 */
class ReportController extends Controller
{
    /** The most rows one Excel export holds. */
    private const EXPORT_LIMIT = 100000;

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

        // A warehouse holds hundreds of thousands of bin balances, so they are never all loaded:
        // the database filters, groups and pages, and costs are looked up for the shown rows only.
        $warehouseId = $filters['warehouse_id'] ?? null;
        $term = filled($filters['search'] ?? null) ? '%'.addcslashes($filters['search'], '\\%_').'%' : null;
        $held = fn () => StockBalance::query()
            ->where('stock_balances.is_virtual', false)
            ->where('stock_balances.quantity', '>', 0)
            ->when($warehouseId, fn ($query, int $id) => $query->where('stock_balances.warehouse_id', $id));
        $matchingSkus = fn ($query) => $query->when($term, fn ($query, string $term) => $query->where(
            fn ($query) => $query->whereLike('skus.code', $term)->orWhereIn('skus.product_id', Product::query()->whereLike('name', $term)->select('id')),
        ));

        if ($byBin) {
            $headings = ['Location', 'SKU', 'Description', 'Lot', 'Status', 'Quantity', 'Unit', ...($showCosts ? ['Value'] : [])];
            $rowsOf = function (Collection $balances) use ($showCosts): Collection {
                $balances->load(['sku.product', 'sku.baseUnit', 'location', 'lot']);
                $costs = $showCosts ? $this->costs->averageCosts($balances->pluck('sku_id')->unique()->values()->all()) : [];

                return $balances->map(fn (StockBalance $balance) => [
                    'location' => $balance->location->code,
                    'sku' => $balance->sku->code,
                    'description' => $balance->sku->description(),
                    'lot' => $balance->lot?->lot_no,
                    'status' => $balance->stock_status->label(),
                    'quantity' => Qty::format($balance->quantity),
                    'unit' => $balance->sku->baseUnit->code,
                    ...($showCosts ? ['value' => $this->costs->valueAt($costs[$balance->sku_id] ?? null, (string) $balance->quantity)] : []),
                ]);
            };
            $inBinOrder = fn ($query) => $matchingSkus($query->join('skus', 'skus.id', '=', 'stock_balances.sku_id'))
                ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
                ->select('stock_balances.*')
                ->orderBy('locations.code')->orderBy('skus.code')->orderBy('stock_balances.id');

            if ($request->boolean('export')) {
                return $this->respondPaged($request, $inBinOrder($held()), $rowsOf, $headings, 'stock-on-hand');
            }

            // Sorting every balance by bin and SKU code is slow, so page by bin instead: count the
            // rows in each bin (a few thousand bins, in code order), then load only the bins on this page.
            $perBin = $matchingSkus($held()->join('locations', 'locations.id', '=', 'stock_balances.location_id')
                ->when($term, fn ($query) => $query->join('skus', 'skus.id', '=', 'stock_balances.sku_id')))
                ->groupBy('stock_balances.location_id', 'locations.code')
                ->orderBy('locations.code')
                ->selectRaw('stock_balances.location_id, COUNT(*) as balances')
                ->pluck('balances', 'location_id');

            $perPage = min(500, max(10, (int) $request->input('per_page', 50)));
            $offset = (max(1, (int) $request->input('page', 1)) - 1) * $perPage;
            [$bins, $seen, $skip] = [[], 0, 0];
            foreach ($perBin as $locationId => $count) {
                if ($seen + $count <= $offset) {
                    $seen += $count;

                    continue;
                }
                if ($bins === []) {
                    $skip = $offset - $seen;
                }
                $bins[] = $locationId;
                $seen += $count;
                if ($seen >= $offset + $perPage) {
                    break;
                }
            }

            $page = $bins === [] ? (new StockBalance)->newCollection() : $inBinOrder($held()->whereIn('stock_balances.location_id', $bins))->get()->slice($skip, $perPage)->values();

            return response()->json(['data' => $rowsOf($page)->values(), 'meta' => ['total' => (int) $perBin->sum()]]);
        }

        // By SKU: walk the SKU list in code order and keep those with stock, then add up only
        // the shown SKUs' balances.
        $headings = ['SKU', 'Description', 'Unit', 'On hand', 'Available', 'Allocated', 'Can promise', 'Quarantine', 'Damaged', ...($showCosts ? ['Value'] : [])];
        $skusWithStock = $matchingSkus(Sku::query()->whereExists(fn ($query) => $query->from('stock_balances')
            ->whereColumn('stock_balances.sku_id', 'skus.id')
            ->where('stock_balances.is_virtual', false)
            ->where('stock_balances.quantity', '>', 0)
            ->when($warehouseId, fn ($query, int $id) => $query->where('stock_balances.warehouse_id', $id))))
            ->orderBy('skus.code');

        $map = function (Collection $skus) use ($held, $warehouseId, $showCosts): Collection {
            $skuIds = $skus->pluck('id')->all();
            $skus->load(['product', 'baseUnit']);
            $sumOf = fn (string $status) => DB::raw("SUM(CASE WHEN stock_status = '{$status}' THEN quantity ELSE 0 END) as {$status}");
            $totals = $held()->whereIn('stock_balances.sku_id', $skuIds)->groupBy('sku_id')
                ->select('sku_id', DB::raw('SUM(quantity) as on_hand'), $sumOf(StockStatus::Available->value), $sumOf(StockStatus::Quarantine->value), $sumOf(StockStatus::Damaged->value))
                ->get()->keyBy('sku_id');
            $reserved = StockReservation::query()->whereIn('status', ReservationStatus::open())->whereIn('sku_id', $skuIds)
                ->when($warehouseId, fn ($query, int $id) => $query->where('warehouse_id', $id))
                ->selectRaw('sku_id, SUM(quantity) as total')->groupBy('sku_id')->pluck('total', 'sku_id');
            $costs = $showCosts ? $this->costs->averageCosts($skuIds) : [];

            return $skus->map(function (Sku $sku) use ($totals, $reserved, $costs, $showCosts) {
                $row = $totals[$sku->id];
                $allocated = Qty::of($reserved[$sku->id] ?? 0);

                return [
                    'sku' => $sku->code,
                    'description' => $sku->description(),
                    'unit' => $sku->baseUnit->code,
                    'on_hand' => Qty::format($row->on_hand),
                    'available' => Qty::format($row->available),
                    'allocated' => Qty::format($allocated),
                    'can_promise' => Qty::format(bcsub(Qty::of($row->available), $allocated, 4)),
                    'quarantine' => Qty::format($row->quarantine),
                    'damaged' => Qty::format($row->damaged),
                    ...($showCosts ? ['value' => $this->costs->valueAt($costs[$sku->id] ?? null, Qty::of($row->on_hand))] : []),
                ];
            });
        };

        return $this->respondPaged($request, $skusWithStock, $map, $headings, 'stock-on-hand');
    }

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

        // Real bins only, newest first, paged in the database. Joins instead of per-row lookups,
        // and the (customer_id, posted_at) index keeps the newest-first scan short.
        $query = StockLedgerEntry::query()
            ->join('locations', 'locations.id', '=', 'stock_ledger_entries.location_id')
            ->whereNotIn('locations.kind', LocationKind::virtual())
            ->when($filters['warehouse_id'] ?? null, fn ($query, int $id) => $query->where('locations.warehouse_id', $id))
            ->when($filters['sku_id'] ?? null, fn ($query, int $id) => $query->where('stock_ledger_entries.sku_id', $id))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->whereIn('stock_ledger_entries.stock_transaction_id', StockTransaction::query()->where('type', $type)->select('id')))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where('stock_ledger_entries.posted_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where('stock_ledger_entries.posted_at', '<', now()->parse($to)->addDay()->startOfDay()))
            ->select('stock_ledger_entries.*')
            ->orderByDesc('stock_ledger_entries.posted_at')
            ->orderByDesc('stock_ledger_entries.id');

        $map = fn (Collection $page): Collection => $page->load(['transaction.poster', 'location', 'sku', 'lot'])->map(fn (StockLedgerEntry $entry) => [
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

        return $this->respondPaged($request, $query, $map, ['Posted', 'Type', 'Location', 'SKU', 'Lot', 'Status', 'Quantity', 'By', 'Note'], 'stock-movements');
    }

    /**
     * Every recorded difference: receiving counts and rejects, cycle count variances, delivery shortfalls.
     */
    public function discrepancies(Request $request): JsonResponse|BinaryFileResponse
    {
        $this->authorizeReport($request);

        // Each list is narrowed to the lines with a difference first; their documents and SKUs
        // are loaded only for those.
        $receiving = ReceiptLine::query()
            ->whereHas('receipt', fn ($query) => $query->whereIn('status', [ReceiptStatus::Discrepancy, ReceiptStatus::Completed]))
            ->get()
            ->filter(fn ($line) => ($line->checked_quantity !== null && bccomp(Qty::of($line->checked_quantity), Qty::of($line->received_quantity), 4) !== 0)
                || bccomp(Qty::of($line->rejected_quantity), '0', 4) > 0
                || ($line->expected_quantity !== null && bccomp($line->finalQuantity(), Qty::of($line->expected_quantity), 4) !== 0))
            ->load(['receipt', 'sku'])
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
            ->whereHas('cycleCount', fn ($query) => $query->whereIn('status', [CycleCountStatus::PendingApproval, CycleCountStatus::Posted]))
            ->get()
            ->filter(fn ($line) => bccomp($line->variance(), '0', 4) !== 0)
            ->load(['sku', 'location', 'cycleCount'])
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
            ->whereHas('package', fn ($query) => $query->where('status', PackageStatus::Delivered))
            ->get()
            ->filter(fn ($item) => bccomp(Qty::of($item->received_quantity), Qty::of($item->quantity), 4) !== 0)
            ->load(['sku', 'package.stockRequest.store'])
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
    /**
     * A report from a database query: one page of rows for the screen, or every row for Excel.
     *
     * @param  Closure(Collection): Collection  $map  turns a page (or the whole export) into report rows
     * @param  list<string>  $headings
     */
    private function respondPaged(Request $request, Builder $query, Closure $map, array $headings, string $name): JsonResponse|BinaryFileResponse
    {
        if ($request->boolean('export')) {
            // A whole warehouse in one sheet can take longer than a screen request is allowed.
            set_time_limit(120);
            $rows = collect();
            (clone $query)->limit(self::EXPORT_LIMIT)->get()->chunk(2000)->each(fn (Collection $chunk) => $rows->push(...$map($chunk->values())->all()));

            return Excel::download(new ArrayExport($headings, $rows->map(fn ($row) => array_values($row))->all()), "warepro-{$name}-".now()->format('Ymd-His').'.xlsx');
        }

        $perPage = min(500, max(10, (int) $request->input('per_page', 50)));
        $page = $query->paginate($perPage);

        return response()->json(['data' => $map($query->getModel()->newCollection($page->items()))->values(), 'meta' => ['total' => $page->total()]]);
    }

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
