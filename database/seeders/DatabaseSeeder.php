<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the permission catalog and default roles. On a developer's machine, also a demo
     * company with a sign-in user (UserFactory's default password) and sample data.
     *
     * Servers install without development packages, so they get no demo user: the first
     * administrator is created with `php artisan warepro:create-admin`.
     */
    public function run(): void
    {
        Artisan::call('warepro:sync-permissions');

        if (! app()->isLocal()) {
            $this->call(DefaultRolesSeeder::class);
            $this->command?->info('Create the first administrator with: php artisan warepro:create-admin');

            return;
        }

        $customer = Customer::query()->firstOrCreate(
            ['code' => '88PB'],
            ['name' => '88 Prestige Brands'],
        );

        $this->call(DefaultRolesSeeder::class);

        app(CurrentCustomer::class)->runAs($customer->id, function () use ($customer): void {
            $email = 'admin@warepro.test';
            $admin = User::query()->where('email', $email)->first()
                ?? User::factory()->for($customer)->create(['name' => 'Demo Admin', 'email' => $email]);

            $admin->syncRoles(Role::query()->where('code', 'administrator')->pluck('id')->all());
        });

        $this->callWith(SampleDataSeeder::class, ['customer' => $customer]);
    }
}
