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

// Approval steps past their time limit are announced to their escalation role.
Schedule::command('warepro:notify-overdue-approvals')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();

// Daily database backup to the disks in BACKUP_DISKS, with old copies cleaned up first and a
// morning check that a recent backup exists (problems are emailed to BACKUP_NOTIFY_EMAIL).
Schedule::command('backup:clean')->dailyAt('01:30')->onOneServer();
Schedule::command('backup:run --only-db')->dailyAt('01:45')->onOneServer()->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('08:10')->onOneServer();
