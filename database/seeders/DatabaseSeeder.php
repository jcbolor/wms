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
     * The public test password of every test user. Only ever seeded on a developer's machine.
     */
    private const TEST_PASSWORD = 'password';

    /**
     * One test user per default role, so every screen and approval can be tried.
     *
     * @var list<array{string, string, string}> name, email, role code
     */
    private const TEST_USERS = [
        ['Demo Admin', 'admin@warepro.com', 'administrator'],
        ['Mia Manager', 'manager@warepro.com', 'warehouse_manager'],
        ['Leo Leader', 'leader@warepro.com', 'team_leader'],
        ['Sam Staff', 'staff@warepro.com', 'warehouse_staff'],
        ['Rita Requestor', 'requestor@warepro.com', 'requestor'],
    ];

    /**
     * Seed the permission catalog and default roles. On a developer's machine, also a demo
     * company, one test user per role (all with TEST_PASSWORD) and sample data.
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
            foreach (self::TEST_USERS as [$name, $email, $roleCode]) {
                $user = User::query()->where('email', $email)->first() ?? new User;
                if (! $user->exists) {
                    $user->forceFill(['customer_id' => $customer->id, 'name' => $name, 'email' => $email, 'password' => self::TEST_PASSWORD]);
                }
                $user->forceFill(['is_active' => true])->save();
                $user->syncRoles(Role::query()->where('code', $roleCode)->pluck('id')->all());
            }
        });

        $this->callWith(SampleDataSeeder::class, ['customer' => $customer]);
    }
}
