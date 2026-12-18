<?php

namespace App\Support\Inventory;

use App\Enums\LocationKind;
use App\Enums\RequestStatus;
use App\Enums\StockTransactionType;
use App\Models\InventoryAdjustment;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;

/**
 * Posts an approved adjustment to the ledger.
 */
class AdjustmentPoster
{
    public function __construct(private StockPoster $poster) {}

    public function post(InventoryAdjustment $adjustment): InventoryAdjustment
    {
        $adjustment->loadMissing(['warehouse', 'location', 'reason']);
        $location = $adjustment->location;
        $quantity = Qty::of($adjustment->quantity);

        if ($adjustment->kind === 'status') {
            $to = new LedgerLine($location, $adjustment->sku_id, $quantity, $adjustment->to_status, $adjustment->lot_id);
            $lines = [$to, $to->opposite($location, $adjustment->from_status)];
            $type = StockTransactionType::StatusChange;
        } else {
            $change = new LedgerLine($location, $adjustment->sku_id, $quantity, $adjustment->to_status, $adjustment->lot_id);
            $lines = [$change, $change->opposite($adjustment->warehouse->locationOfKind(LocationKind::Adjustment))];
            $type = StockTransactionType::Adjustment;
        }

        $this->poster->post($type, $adjustment->warehouse, $lines, "adjustment-{$adjustment->id}", $adjustment, $adjustment->reason->name);

        $adjustment->forceFill(['status' => RequestStatus::Completed, 'posted_at' => now()])->save();

        return $adjustment;
    }
}
