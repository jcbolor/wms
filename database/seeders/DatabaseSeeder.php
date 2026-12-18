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
     * The password every team account gets on a developer's machine.
     */
    private const LOCAL_PASSWORD = 'password';

    /**
     * One account per default role, so every screen and approval can be used.
     *
     * @var list<array{string, string, string}> name, email, role code
     */
    private const TEAM = [
        ['Demo Admin', 'admin@warepro.com', 'administrator'],
        ['Mia Manager', 'manager@warepro.com', 'warehouse_manager'],
        ['Leo Leader', 'leader@warepro.com', 'team_leader'],
        ['Sam Staff', 'staff@warepro.com', 'warehouse_staff'],
        ['Rita Requestor', 'requestor@warepro.com', 'requestor'],
    ];

    /**
     * Seed the permission catalog, the company with its default roles, and one account per role.
     * A developer's machine also gets sample warehouses, stores and SKUs.
     *
     * On a server the accounts' password comes from WAREPRO_SEED_PASSWORD in .env, never from
     * this public code; without it the accounts are skipped. Existing accounts keep their password.
     */
    public function run(): void
    {
        Artisan::call('warepro:sync-permissions');

        $customer = Customer::query()->firstOrCreate(
            ['code' => config('warepro.seed.company_code')],
            ['name' => config('warepro.seed.company_name')],
        );

        $this->call(DefaultRolesSeeder::class);
        $this->seedTeam($customer, app()->isLocal() ? self::LOCAL_PASSWORD : config('warepro.seed.password'));

        if (app()->isLocal()) {
            $this->callWith(SampleDataSeeder::class, ['customer' => $customer]);
        }
    }

    private function seedTeam(Customer $customer, ?string $password): void
    {
        if (blank($password) || strlen($password) < 8) {
            $this->command?->warn('Team accounts skipped: set WAREPRO_SEED_PASSWORD (at least 8 characters) in .env, then run php artisan config:clear and db:seed again.');

            return;
        }

        app(CurrentCustomer::class)->runAs($customer->id, function () use ($customer, $password): void {
            foreach (self::TEAM as [$name, $email, $roleCode]) {
                $user = User::query()->where('email', $email)->first() ?? new User;

                if ($user->exists && $user->customer_id !== $customer->id) {
                    $this->command?->warn("{$email} skipped: it belongs to another company.");

                    continue;
                }
                if (! $user->exists) {
                    $user->forceFill(['customer_id' => $customer->id, 'name' => $name, 'email' => $email, 'password' => $password]);
                }
                $user->forceFill(['is_active' => true])->save();
                $user->syncRoles(array_values(array_unique([
                    ...$user->roles()->pluck('roles.id')->all(),
                    ...Role::query()->where('code', $roleCode)->pluck('id')->all(),
                ])));

                $this->command?->line("  {$email} ".($user->wasRecentlyCreated ? 'created' : 'already there, password unchanged'));
            }
        });
    }
}
