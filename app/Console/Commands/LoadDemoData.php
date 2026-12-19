<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\Demo\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('warepro:demo-data {--company= : Company code (default: the seeded company)} {--force : Do not ask for confirmation}')]
#[Description('Fill an empty company with a month of demo activity and work waiting for every role')]
class LoadDemoData extends Command
{
    public function handle(DemoData $demo): int
    {
        $customer = Customer::query()->where('code', $this->option('company') ?: config('warepro.seed.company_code'))->first();
        if ($customer === null) {
            $this->components->error('No such company. Run `php artisan db:seed --force` first, or pass --company=CODE.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Load demo data into {$customer->name} ({$customer->code})?", true)) {
            return self::FAILURE;
        }

        try {
            $demo->load($customer, fn (string $step) => $this->components->info($step));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Demo data loaded. Sign in with the team accounts to see work waiting for each role.');

        return self::SUCCESS;
    }
}
