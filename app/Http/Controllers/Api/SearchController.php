<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\CycleCount;
use App\Models\InventoryAdjustment;
use App\Models\Location;
use App\Models\Package;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Models\StockRequest;
use App\Models\StockReturn;
use App\Models\Store;
use App\Models\TransferRequest;
use App\Models\User;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box in the top bar: SKUs, bins, documents and people, grouped by kind.
 * Each group appears only to people allowed to open what it links to.
 * A record matches when a searched field starts with what was typed or, for codes and names,
 * when every word typed starts a word in it. Both can use an index.
 */
class SearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $user = $request->user();
        $term = addcslashes(trim($data['q']), '\\%_').'%';
        $words = $this->words($data['q']);
        $can = fn (Permission ...$permissions) => collect($permissions)->contains(fn (Permission $permission) => $user->can($permission->value));
        $groups = [];

        if ($can(Permission::MasterDataView, Permission::StockView)) {
            $groups[] = $this->group('SKUs', $this->firstOfAny([
                Sku::query()->whereLike('code', $term),
                $this->whereWordsStart(Sku::query(), ['code'], $words),
                Sku::query()->whereIn('product_id', Product::query()->select('id')->whereLike('name', $term)),
                Sku::query()->whereIn('product_id', $this->whereWordsStart(Product::query()->select('id'), ['name'], $words)),
                Sku::query()->whereIn('id', SkuUnit::query()->select('sku_id')->whereLike('barcode', $term)),
            ], 'code', with: ['product'])
                ->map(fn (Sku $sku) => $this->hit($sku->code, $sku->description(), 'sku', ['name' => 'products', 'query' => ['search' => $sku->code]])));
        }

        if ($can(Permission::MasterDataView)) {
            $groups[] = $this->group('Bins', Location::query()
                ->with('warehouse')
                ->whereLike('code', $term)
                ->orderBy('code')->limit(self::PER_GROUP)->get()
                ->map(fn (Location $location) => $this->hit($location->code, "{$location->warehouse->name} · {$location->kind->label()}", 'bin', ['name' => 'locations', 'query' => ['warehouse' => $location->warehouse_id, 'search' => $location->code]])));
        }

        if ($can(Permission::ReceivingPerform, Permission::ReceivingCheck, Permission::StockView)) {
            $groups[] = $this->group('Receipts', $this->firstOfAny([
                Receipt::query()->whereLike('receipt_no', $term),
                Receipt::query()->whereLike('reference', $term),
                Receipt::query()->whereLike('supplier_name', $term),
                $this->whereWordsStart(Receipt::query(), ['reference', 'supplier_name'], $words),
            ], 'id', 'desc')
                ->map(fn (Receipt $receipt) => $this->hit($receipt->receipt_no, collect([$receipt->reference, $receipt->supplier_name, $receipt->status->label()])->filter()->implode(' · '), 'receipt', ['name' => 'receipt', 'params' => ['id' => $receipt->id]])));
        }

        if ($can(Permission::StockRequestsView, Permission::StockRequestsCreate, Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform)) {
            $requests = $this->firstOfAny([
                StockRequest::query()->whereLike('request_no', $term),
                StockRequest::query()->whereIn('store_id', Store::query()->select('id')->whereLike('name', $term)),
                StockRequest::query()->whereIn('store_id', $this->whereWordsStart(Store::query()->select('id'), ['name'], $words)),
            ], 'id', 'desc', ['store'])
                ->map(fn (StockRequest $stockRequest) => $this->hit($stockRequest->request_no, "{$stockRequest->store->name} · {$stockRequest->status->label()}", 'stock_request', ['name' => 'stock-request', 'params' => ['id' => $stockRequest->id]]));

            $packages = Package::query()
                ->whereLike('package_no', $term)
                ->with('stockRequest')
                ->orderByDesc('id')->limit(self::PER_GROUP)->get()
                ->map(fn (Package $package) => $this->hit($package->package_no, "Package of {$package->stockRequest->request_no} · {$package->status->label()}", 'package', ['name' => 'stock-request', 'params' => ['id' => $package->stock_request_id]]));

            $groups[] = $this->group('Stock requests and packages', $requests->concat($packages));
        }

        if ($can(Permission::TransfersRequest, Permission::TransfersPerform, Permission::AdjustmentsRequest, Permission::CountsManage, Permission::CountsPerform, Permission::StockView)) {
            $groups[] = $this->group('Inventory', collect()
                ->concat(TransferRequest::query()->whereLike('transfer_no', $term)->orderByDesc('id')->limit(self::PER_GROUP)->get()
                    ->map(fn ($transfer) => $this->hit($transfer->transfer_no, "Bin transfer · {$transfer->status->label()}", 'transfer', ['name' => 'transfers'])))
                ->concat(InventoryAdjustment::query()->whereLike('adjustment_no', $term)->orderByDesc('id')->limit(self::PER_GROUP)->get()
                    ->map(fn ($adjustment) => $this->hit($adjustment->adjustment_no, "Adjustment · {$adjustment->status->label()}", 'adjustment', ['name' => 'adjustments'])))
                ->concat(CycleCount::query()->whereLike('count_no', $term)->orderByDesc('id')->limit(self::PER_GROUP)->get()
                    ->map(fn ($count) => $this->hit($count->count_no, "Cycle count · {$count->status->label()}", 'count', ['name' => 'cycle-count', 'params' => ['id' => $count->id]]))));
        }

        if ($can(Permission::ReturnsReceive, Permission::StockView, Permission::ApprovalsView)) {
            $groups[] = $this->group('Returns', StockReturn::query()
                ->with('store')
                ->whereLike('return_no', $term)
                ->orderByDesc('id')->limit(self::PER_GROUP)->get()
                ->map(fn (StockReturn $return) => $this->hit($return->return_no, "{$return->store->name} · {$return->status->label()}", 'return', ['name' => 'returns'])));
        }

        if ($can(Permission::UsersView)) {
            $people = fn () => User::query()->where('customer_id', app(CurrentCustomer::class)->id());
            $groups[] = $this->group('People', $this->firstOfAny([
                $people()->whereLike('name', $term),
                $people()->whereLike('email', $term),
                $this->whereWordsStart($people(), ['name'], $words),
            ], 'name')
                ->map(fn (User $person) => $this->hit($person->name, $person->email, 'user', ['name' => 'users', 'query' => ['search' => $person->email]])));
        }

        return response()->json(['data' => array_values(array_filter($groups, fn (array $group) => $group['items'] !== []))]);
    }

    /**
     * The first records, in the given order, that match any one of the queries.
     * Each query is one field, so the database can use that field's index; a single query
     * with "or" between the fields would read every record of the company instead.
     *
     * @template TModel of Model
     *
     * @param  non-empty-list<Builder<TModel>>  $queries  all on the same model
     * @param  list<string>  $with
     * @return EloquentCollection<int, TModel>
     */
    private function firstOfAny(array $queries, string $orderBy, string $direction = 'asc', array $with = []): EloquentCollection
    {
        $model = $queries[0]->getModel();
        $keys = collect($queries)
            ->flatMap(fn (Builder $query) => $query->orderBy($orderBy, $direction)->limit(self::PER_GROUP)->pluck($model->getQualifiedKeyName()))
            ->unique();

        if ($keys->isEmpty()) {
            return $model->newCollection();
        }

        return $model->newQuery()->with($with)->whereKey($keys)->orderBy($orderBy, $direction)->limit(self::PER_GROUP)->get();
    }

    /**
     * The words typed, as letters and digits. The database's word index leaves out short words,
     * so they are dropped when a longer word is there to search by.
     *
     * @return list<string>
     */
    private function words(string $typed): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $typed, -1, PREG_SPLIT_NO_EMPTY);
        $long = array_values(array_filter($words, fn (string $word) => mb_strlen($word) >= (int) config('warepro.search.min_word_length')));

        return $long === [] ? $words : $long;
    }

    /**
     * Keep the records in which every word typed starts a word of the given fields, so "helmet"
     * finds "Sample cycling helmet" and "eye" finds "SMP-EYE-01".
     * MariaDB and MySQL answer this from the full-text index on those fields. Other databases
     * have none, so they compare the text itself, taking a space or a hyphen as the start of a word.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  non-empty-list<string>  $columns  the fields of one full-text index, in its order
     * @param  list<string>  $words  letters and digits only
     * @return Builder<TModel>
     */
    private function whereWordsStart(Builder $query, array $columns, array $words): Builder
    {
        if ($words === []) {
            return $query->whereRaw('1 = 0');
        }

        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $query->whereFullText($columns, collect($words)->map(fn (string $word) => "+{$word}*")->implode(' '), ['mode' => 'boolean']);
        }

        foreach ($words as $word) {
            $query->where(function (Builder $query) use ($columns, $word) {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, "{$word}%")->orWhereLike($column, "% {$word}%")->orWhereLike($column, "%-{$word}%");
                }
            });
        }

        return $query;
    }

    /**
     * @param  iterable<array<string, mixed>>  $items
     * @return array{title: string, items: list<array<string, mixed>>}
     */
    private function group(string $title, iterable $items): array
    {
        return ['title' => $title, 'items' => collect($items)->take(self::PER_GROUP * 2)->values()->all()];
    }

    /**
     * @param  array<string, mixed>  $route
     * @return array<string, mixed>
     */
    private function hit(string $title, ?string $subtitle, string $kind, array $route): array
    {
        return ['title' => $title, 'subtitle' => $subtitle, 'kind' => $kind, 'route' => $route];
    }
}
