<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\StockBalance;
use App\Support\Stock\AvailableStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class StockController extends Controller
{
    /**
     * Everything in one location, per SKU, lot and status, with what can still be moved.
     */
    public function location(Location $location, AvailableStock $available): JsonResponse
    {
        abort_unless(Gate::any([Permission::StockView->value, Permission::TransfersRequest->value, Permission::AdjustmentsRequest->value, Permission::CountsManage->value]), Response::HTTP_FORBIDDEN);

        $balances = StockBalance::query()
            ->where('location_id', $location->id)
            ->where('quantity', '>', 0)
            ->with(['sku.product', 'sku.baseUnit', 'lot'])
            ->get();

        return response()->json(['data' => $balances->map(fn (StockBalance $balance) => [
            'sku' => ['id' => $balance->sku->id, 'code' => $balance->sku->code, 'description' => $balance->sku->description(), 'unit' => $balance->sku->baseUnit->code],
            'lot_id' => $balance->lot_id ?: null,
            'lot_no' => $balance->lot?->lot_no,
            'status' => $balance->stock_status->value,
            'status_label' => $balance->stock_status->label(),
            'quantity' => $balance->quantity,
            'movable' => $balance->stock_status->value === 'available'
                ? $available->atLocation($location->id, $balance->sku_id, $balance->lot_id ?: null)
                : $balance->quantity,
        ])->values()]);
    }
}
