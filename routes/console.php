<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly proof that the stock ledger balances and the cached balances match it; affected
// companies' settings managers are emailed when it fails.
Schedule::command('warepro:verify-ledger --notify')->dailyAt('02:15')->onOneServer()->withoutOverlapping();

// What moved yesterday, for the people who get stock alerts.
Schedule::command('warepro:daily-stock-summary')->dailyAt('07:00')->onOneServer();

// Notifications older than each company keeps them leave the Notifications page.
Schedule::command('warepro:prune-notifications')->dailyAt('03:10')->onOneServer();

// Approval steps past their time limit are announced to their escalation role.
Schedule::command('warepro:notify-overdue-approvals')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
