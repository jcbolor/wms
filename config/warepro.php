<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default customer settings
    |--------------------------------------------------------------------------
    |
    | Used until a customer saves its own value on the Settings screen.
    |
    */

    'settings' => [
        // How stock is chosen for picking: "fifo" (oldest stock first) or "fefo" (earliest expiry first).
        'allocation_strategy' => 'fifo',

        // How far a received quantity may exceed the expected quantity, in percent, before it needs approval.
        'over_receipt_tolerance_percent' => 0,

        // Whether a second person must recount every receipt before it is completed.
        'require_receiving_check' => true,

        // Whether a second person must verify packed contents before dispatch.
        'require_pack_verification' => true,

        // Whether what a request could not ship is carried to a new request that fills when stock arrives.
        'create_backorders' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Default document number prefixes
    |--------------------------------------------------------------------------
    |
    | Written to a customer's document_sequences the first time a number is needed;
    | each customer can change its own prefixes afterwards.
    |
    */

    'document_prefixes' => [
        'receipt' => 'RCV',
        'transfer' => 'TRF',
        'adjustment' => 'ADJ',
        'count' => 'CNT',
        'stock_request' => 'REQ',
        'package' => 'PKG',
        'dispatch' => 'DSP',
        'return' => 'RTN',
    ],

];
