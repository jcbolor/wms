<?php

namespace App\Enums;

/**
 * What a stock transaction records. Each type is a code path, so the list lives in code.
 */
enum StockTransactionType: string
{
    case OpeningBalance = 'opening_balance';
    case Receipt = 'receipt';
    case Putaway = 'putaway';
    case Transfer = 'transfer';
    case Pick = 'pick';
    case Dispatch = 'dispatch';
    case Adjustment = 'adjustment';
    case CountAdjustment = 'count_adjustment';
    case StatusChange = 'status_change';
    case Return = 'return';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::OpeningBalance => 'Opening balance',
            self::Receipt => 'Receipt',
            self::Putaway => 'Put-away',
            self::Transfer => 'Bin transfer',
            self::Pick => 'Pick',
            self::Dispatch => 'Dispatch',
            self::Adjustment => 'Adjustment',
            self::CountAdjustment => 'Count adjustment',
            self::StatusChange => 'Status change',
            self::Return => 'Return',
            self::Reversal => 'Reversal',
        };
    }
}
