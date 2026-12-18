<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly proof that the stock ledger balances and the cached balances match it.
Schedule::command('warepro:verify-ledger')->dailyAt('02:15')->onOneServer()->withoutOverlapping();
