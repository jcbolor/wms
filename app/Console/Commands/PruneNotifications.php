<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('warepro:prune-notifications')]
#[Description('Remove notifications older than each company keeps them (Settings → notification history)')]
class PruneNotifications extends Command
{
    public function handle(): int
    {
        $removed = 0;

        foreach (Customer::query()->get() as $customer) {
            $removed += DB::table('notifications')
                ->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', User::query()->where('customer_id', $customer->id)->select('id'))
                ->where('created_at', '<', now()->subDays((int) $customer->setting('notification_history_days')))
                ->delete();
        }

        $this->components->info("Old notifications removed: {$removed}.");

        return self::SUCCESS;
    }
}
