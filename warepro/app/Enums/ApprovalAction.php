<?php

namespace App\Enums;

/**
 * The warehouse actions that can require approval. Each one maps to a workflow in code;
 * who approves, in what order, and the auto-approve limits are set per customer in approval_rules.
 */
enum ApprovalAction: string
{
    case StockRequest = 'stock_request';
    case BinTransfer = 'bin_transfer';
    case ReceivingDiscrepancy = 'receiving_discrepancy';
    case InventoryAdjustment = 'inventory_adjustment';
    case CycleCountVariance = 'cycle_count_variance';
    case ReturnDisposition = 'return_disposition';

    public function label(): string
    {
        return match ($this) {
            self::StockRequest => 'Stock request',
            self::BinTransfer => 'Bin transfer',
            self::ReceivingDiscrepancy => 'Receiving discrepancy',
            self::InventoryAdjustment => 'Inventory adjustment',
            self::CycleCountVariance => 'Cycle count variance',
            self::ReturnDisposition => 'Return disposition',
        };
    }
}
