<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Support\Demo\DemoData;
use Illuminate\Database\Seeder;

/**
 * Everything DatabaseSeeder sets up, plus a month of demo activity for client demos:
 *
 *     php artisan migrate:fresh --seed --seeder=DemoSeeder --force
 *
 * Kept apart from DatabaseSeeder so seeding a live company never fills it with demo data.
 */
class DemoSeeder extends Seeder
{
    public function run(DemoData $demo): void
    {
        $this->call(DatabaseSeeder::class);

        $customer = Customer::query()->where('code', config('warepro.seed.company_code'))->firstOrFail();
        $demo->load($customer, fn (string $step) => $this->command?->info($step));
    }
}
