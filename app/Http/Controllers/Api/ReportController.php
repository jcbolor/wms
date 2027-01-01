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
use App\Support\Search\WordSearch;
use App\Support\Stock\CostService;
use App\Support\Stock\Qty;
use App\Support\Tenancy\CurrentCustomer;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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

    /** How many rows of an export are read from the database at a time. */
    private const EXPORT_CHUNK = 2000;

    public function __construct(private CostService $costs, private WordSearch $wordSearch) {}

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
        $term = filled($filters['search'] ?? null) ? $this->wordSearch->startingWith($filters['search']) : null;
        $words = $this->wordSearch->words($filters['search'] ?? '');
        $held = fn () => StockBalance::query()
            ->where('stock_balances.is_virtual', false)
            ->where('stock_balances.quantity', '>', 0)
            ->when($warehouseId, fn ($query, int $id) => $query->where('stock_balances.warehouse_id', $id));
        // One lookup per field, so each can use its index.
        $matchingSkus = fn ($query) => $query->when($term, fn ($query, string $term) => $query->whereIn(
            'skus.id',
            Sku::query()->select('id')->whereLike('code', $term)
                ->union($this->wordSearch->whereWordsStart(Sku::query()->select('id'), ['code'], $words))
                ->union(Sku::query()->select('id')->whereIn('product_id', Product::query()->select('id')->whereLike('name', $term)))
                ->union(Sku::query()->select('id')->whereIn('product_id', $this->wordSearch->whereWordsStart(Product::query()->select('id'), ['name'], $words))),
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

        return $this->respondPaged($request, $query, $map, ['Posted', 'Type', 'Location', 'SKU', 'Lot', 'Status', 'Quantity', 'By', 'Note'], 'stock-movements', rememberTotalFor: $filters);
    }

    /**
     * Every recorded difference: receiving counts and rejects, cycle count variances, delivery shortfalls.
     */
    public function discrepancies(Request $request): JsonResponse|BinaryFileResponse
    {
        $this->authorizeReport($request);

        // The database picks out the lines with a difference, newest first, and pages them; the
        // documents and SKUs are then loaded for the shown lines only, never the whole history.
        $receiving = ReceiptLine::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_lines.receipt_id')
            ->whereIn('receipts.status', [ReceiptStatus::Discrepancy, ReceiptStatus::Completed])
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereNotNull('receipt_lines.checked_quantity')->whereRaw('receipt_lines.checked_quantity <> COALESCE(receipt_lines.received_quantity, 0)'))
                ->orWhere('receipt_lines.rejected_quantity', '>', 0)
                ->orWhere(fn ($query) => $query->whereNotNull('receipt_lines.expected_quantity')->whereRaw('COALESCE(receipt_lines.checked_quantity, receipt_lines.received_quantity, 0) <> receipt_lines.expected_quantity')))
            ->selectRaw("'receiving' as source, receipt_lines.id as id, receipts.updated_at as happened_at");

        $counts = CycleCountLine::query()
            ->join('cycle_counts', 'cycle_counts.id', '=', 'cycle_count_lines.cycle_count_id')
            ->whereIn('cycle_counts.status', [CycleCountStatus::PendingApproval, CycleCountStatus::Posted])
            ->whereRaw('COALESCE(cycle_count_lines.recount_quantity, cycle_count_lines.counted_quantity, 0) <> COALESCE(cycle_count_lines.system_quantity, 0)')
            ->selectRaw("'count' as source, cycle_count_lines.id as id, cycle_count_lines.updated_at as happened_at");

        $deliveries = PackageItem::query()
            ->join('packages', 'packages.id', '=', 'package_items.package_id')
            ->where('packages.status', PackageStatus::Delivered)
            ->whereRaw('COALESCE(package_items.received_quantity, 0) <> package_items.quantity')
            ->selectRaw("'delivery' as source, package_items.id as id, packages.received_at as happened_at");

        $differences = $receiving->toBase()
            ->unionAll($counts->toBase())
            ->unionAll($deliveries->toBase())
            ->orderByDesc('happened_at')
            ->orderBy('source')
            ->orderByDesc('id');

        $headings = ['Date', 'Kind', 'Document', 'SKU', 'Expected', 'Actual', 'Difference', 'Note'];

        if ($request->boolean('export')) {
            set_time_limit(120);
            $rows = [];
            $differences->limit(self::EXPORT_LIMIT)->chunk(self::EXPORT_CHUNK, function (Collection $chunk) use (&$rows): void {
                foreach ($this->discrepancyRows($chunk) as $row) {
                    $rows[] = array_values($row);
                }
            });

            return Excel::download(new ArrayExport($headings, $rows), 'warepro-discrepancies-'.now()->format('Ymd-His').'.xlsx');
        }

        $perPage = min(500, max(10, (int) $request->input('per_page', 50)));
        $page = $differences->paginate($perPage);

        return response()->json(['data' => $this->discrepancyRows(collect($page->items()))->values(), 'meta' => ['total' => $page->total()]]);
    }

    /**
     * The report rows for a page of differences, in the same order.
     *
     * @param  Collection<int, object{source: string, id: int}>  $differences
     * @return Collection<int, array<string, mixed>>
     */
    private function discrepancyRows(Collection $differences): Collection
    {
        $idsOf = fn (string $source): array => $differences->where('source', $source)->pluck('id')->all();

        $lines = [
            'receiving' => ReceiptLine::query()->with(['receipt', 'sku'])->findMany($idsOf('receiving'))->keyBy('id'),
            'count' => CycleCountLine::query()->with(['sku', 'location', 'cycleCount'])->findMany($idsOf('count'))->keyBy('id'),
            'delivery' => PackageItem::query()->with(['sku', 'package.stockRequest.store'])->findMany($idsOf('delivery'))->keyBy('id'),
        ];

        return $differences->map(function (object $difference) use ($lines): array {
            $line = $lines[$difference->source][$difference->id];

            return match ($difference->source) {
                'receiving' => [
                    'date' => $line->receipt->updated_at->toIso8601String(),
                    'kind' => 'Receiving',
                    'document' => $line->receipt->receipt_no,
                    'sku' => $line->sku->code,
                    'expected' => Qty::format($line->expected_quantity ?? $line->received_quantity),
                    'actual' => Qty::format($line->finalQuantity()),
                    'difference' => Qty::format(bcsub($line->finalQuantity(), Qty::of($line->expected_quantity ?? $line->received_quantity), 4)),
                    'note' => $line->reject_reason ? 'Rejected '.Qty::format($line->rejected_quantity).': '.$line->reject_reason : null,
                ],
                'count' => [
                    'date' => $line->updated_at->toIso8601String(),
                    'kind' => 'Cycle count',
                    'document' => $line->cycleCount?->count_no,
                    'sku' => $line->sku->code,
                    'expected' => Qty::format($line->system_quantity),
                    'actual' => Qty::format($line->finalQuantity()),
                    'difference' => Qty::format($line->variance()),
                    'note' => "Bin {$line->location->code}",
                ],
                'delivery' => [
                    'date' => $line->package->received_at?->toIso8601String(),
                    'kind' => 'Delivery',
                    'document' => $line->package->package_no,
                    'sku' => $line->sku->code,
                    'expected' => Qty::format($line->quantity),
                    'actual' => Qty::format($line->received_quantity),
                    'difference' => Qty::format(bcsub(Qty::of($line->received_quantity), Qty::of($line->quantity), 4)),
                    'note' => trim($line->package->stockRequest->store->name.' '.($line->package->receive_note ? '· '.$line->package->receive_note : '')),
                ],
            };
        });
    }

    private function authorizeReport(Request $request): void
    {
        abort_unless(Gate::any([Permission::ReportsView->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);
        abort_if($request->boolean('export') && ! $request->user()->can(Permission::ReportsExport->value), Response::HTTP_FORBIDDEN);
    }

    /**
     * A report from a database query: one page of rows for the screen, or every row for Excel.
     *
     * @param  Closure(Collection): Collection  $map  turns a page (or a part of the export) into report rows
     * @param  list<string>  $headings
     * @param  array<string, mixed>|null  $rememberTotalFor  the report's filters, when counting its rows is slow
     *                                                       enough that the total is kept for a short while
     */
    private function respondPaged(Request $request, Builder $query, Closure $map, array $headings, string $name, ?array $rememberTotalFor = null): JsonResponse|BinaryFileResponse
    {
        if ($request->boolean('export')) {
            // A whole warehouse in one sheet can take longer than a screen request is allowed.
            set_time_limit(120);
            // Read and turned into rows a part at a time, so the models of the whole export
            // are never in memory together.
            $rows = [];
            (clone $query)->limit(self::EXPORT_LIMIT)->chunk(self::EXPORT_CHUNK, function (Collection $chunk) use (&$rows, $map): void {
                foreach ($map($chunk) as $row) {
                    $rows[] = array_values($row);
                }
            });

            return Excel::download(new ArrayExport($headings, $rows), "warepro-{$name}-".now()->format('Ymd-His').'.xlsx');
        }

        $perPage = min(500, max(10, (int) $request->input('per_page', 50)));

        if ($rememberTotalFor === null) {
            $page = $query->paginate($perPage);

            return response()->json(['data' => $map($query->getModel()->newCollection($page->items()))->values(), 'meta' => ['total' => $page->total()]]);
        }

        // Counting every matching row costs far more than reading one page of them, so the
        // total is counted once and reused while someone pages through the same report.
        $total = Cache::remember(
            sprintf('report-total:%d:%s:%s', app(CurrentCustomer::class)->id(), $name, md5(json_encode($rememberTotalFor))),
            (int) config('warepro.cache.report_total_seconds'),
            fn (): int => $query->toBase()->getCountForPagination(),
        );
        $page = $query->forPage(max(1, (int) $request->input('page', 1)), $perPage)->get();

        return response()->json(['data' => $map($page)->values(), 'meta' => ['total' => $total]]);
    }
}
