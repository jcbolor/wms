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
     * Seed the application's database with local development data.
     *
     * The sign-in user gets UserFactory's default password.
     */
    public function run(): void
    {
        Artisan::call('warepro:sync-permissions');

        $customer = Customer::query()->firstOrCreate(
            ['code' => '88PB'],
            ['name' => '88 Prestige Brands'],
        );

        $this->call(DefaultRolesSeeder::class);

        app(CurrentCustomer::class)->runAs($customer->id, function () use ($customer): void {
            $admin = User::query()->where('email', 'admin@warepro.test')->first()
                ?? User::factory()->for($customer)->create(['name' => 'Demo Admin', 'email' => 'admin@warepro.test']);

            $admin->syncRoles(Role::query()->where('code', 'administrator')->pluck('id')->all());
        });

        if (app()->isLocal()) {
            $this->callWith(SampleDataSeeder::class, ['customer' => $customer]);
        }
    }
}
