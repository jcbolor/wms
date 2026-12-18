<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\CycleCount;
use App\Models\InventoryAdjustment;
use App\Models\Location;
use App\Models\Package;
use App\Models\Receipt;
use App\Models\Sku;
use App\Models\StockRequest;
use App\Models\StockReturn;
use App\Models\TransferRequest;
use App\Models\User;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box in the top bar: SKUs, bins, documents and people, grouped by kind.
 * Each group appears only to people allowed to open what it links to.
 */
class SearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $user = $request->user();
        $term = '%'.addcslashes(trim($data['q']), '\\%_').'%';
        $can = fn (Permission ...$permissions) => collect($permissions)->contains(fn (Permission $permission) => $user->can($permission->value));
        $groups = [];

        if ($can(Permission::MasterDataView, Permission::StockView)) {
            $groups[] = $this->group('SKUs', Sku::query()
                ->with('product')
                ->where(fn ($query) => $query->whereLike('code', $term)
                    ->orWhereHas('product', fn ($query) => $query->whereLike('name', $term))
                    ->orWhereHas('units', fn ($query) => $query->whereLike('barcode', $term)))
                ->orderBy('code')->limit(self::PER_GROUP)->get()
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
            $groups[] = $this->group('Receipts', Receipt::query()
                ->where(fn ($query) => $query->whereLike('receipt_no', $term)->orWhereLike('reference', $term)->orWhereLike('supplier_name', $term))
                ->orderByDesc('id')->limit(self::PER_GROUP)->get()
                ->map(fn (Receipt $receipt) => $this->hit($receipt->receipt_no, collect([$receipt->reference, $receipt->supplier_name, $receipt->status->label()])->filter()->implode(' · '), 'receipt', ['name' => 'receipt', 'params' => ['id' => $receipt->id]])));
        }

        if ($can(Permission::StockRequestsView, Permission::StockRequestsCreate, Permission::PickingPerform, Permission::PackingPerform, Permission::DispatchPerform)) {
            $requests = StockRequest::query()
                ->with('store')
                ->where(fn ($query) => $query->whereLike('request_no', $term)->orWhereHas('store', fn ($query) => $query->whereLike('name', $term)))
                ->orderByDesc('id')->limit(self::PER_GROUP)->get()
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
            $groups[] = $this->group('People', User::query()
                ->where('customer_id', app(CurrentCustomer::class)->id())
                ->where(fn ($query) => $query->whereLike('name', $term)->orWhereLike('email', $term))
                ->orderBy('name')->limit(self::PER_GROUP)->get()
                ->map(fn (User $person) => $this->hit($person->name, $person->email, 'user', ['name' => 'users', 'query' => ['search' => $person->email]])));
        }

        return response()->json(['data' => array_values(array_filter($groups, fn (array $group) => $group['items'] !== []))]);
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
