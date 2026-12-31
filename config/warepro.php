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

    // Set at run time (not in .env) to hold back every email and push, e.g. while demo data is built.
    'notifications_paused' => false,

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

        // Days within which a new receipt with the same supplier and reference as an earlier one
        // asks "Same delivery?" before saving. 0 turns the question off.
        'duplicate_reference_days' => 30,

        // Whether the escalation role is emailed when an approval runs past its time limit. Every
        // other alert is pushed and kept on the Notifications page, never emailed.
        'email_notifications' => true,

        // How many days notifications stay on each person's Notifications page.
        'notification_history_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | How long slow figures are kept
    |--------------------------------------------------------------------------
    |
    | Figures that read the whole stock ledger are worked out once and reused for this many
    | seconds, per company, so they are not recounted for every person on every refresh.
    | 0 works them out every time.
    |
    */

    'cache' => [
        // The dashboard's stock snapshot: units on hand, SKUs in stock, quarantine and value.
        'dashboard_stock_seconds' => 60,

        // The number of rows in the stock movements report, for the same filters.
        'report_total_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | The search box in the top bar finds codes and names by the words in them.
    | The database leaves words shorter than this out of its word index, so
    | they are left out of a search that also has longer words. It must equal
    | the database server's innodb_ft_min_token_size.
    |
    */

    'search' => [
        'min_word_length' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Team accounts created by `php artisan db:seed`
    |--------------------------------------------------------------------------
    |
    | The company the seeded accounts belong to, and their starting password.
    | Without WAREPRO_SEED_PASSWORD, new accounts get "password"; change them before going live.
    |
    */

    'seed' => [
        'company_code' => env('WAREPRO_SEED_COMPANY_CODE', '88PB'),
        'company_name' => env('WAREPRO_SEED_COMPANY_NAME', '88 Prestige Brands'),
        'password' => env('WAREPRO_SEED_PASSWORD'),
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
