<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\Demo\ResetData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('warepro:reset-data {--company= : Company code (default: the seeded company)} {--keep-master-data : Keep products, warehouses, bins, stores and suppliers}')]
#[Description('Delete a company\'s stock, documents and master data to start real work. Accounts, roles, approval rules, settings and the audit log stay.')]
class ResetCompanyData extends Command
{
    public function handle(ResetData $reset): int
    {
        $customer = Customer::query()->where('code', $this->option('company') ?: config('warepro.seed.company_code'))->first();
        if ($customer === null) {
            $this->components->error('No such company. Pass --company=CODE.');

            return self::FAILURE;
        }

        $what = $this->option('keep-master-data')
            ? 'all stock and documents'
            : 'all stock, documents, products, warehouses, bins, stores and suppliers';
        $this->components->warn("This permanently deletes {$what} of {$customer->name}. It cannot be undone.");

        if ($this->ask("Type the company code ({$customer->code}) to continue") !== $customer->code) {
            $this->components->info('Nothing was deleted.');

            return self::FAILURE;
        }

        $deleted = $reset->reset($customer, (bool) $this->option('keep-master-data'));

        $this->components->info('Deleted '.array_sum($deleted).' records. Accounts, roles, approval rules and settings were kept.');
        $this->call('warepro:verify-ledger');

        return self::SUCCESS;
    }
}
