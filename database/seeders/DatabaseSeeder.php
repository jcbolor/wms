<?php

namespace Database\Seeders;

use App\Enums\ApprovalAction;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Support\Approvals\SaveApprovalRule;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * The starting password of every new team account, unless WAREPRO_SEED_PASSWORD sets another.
     */
    private const DEFAULT_PASSWORD = 'password';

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
     * Who approves the starter approval rules. Admins change the rules on the Approval rules page.
     */
    private const STARTER_APPROVER_ROLE = 'warehouse_manager';

    /**
     * Seed the permission catalog, the company with its default roles, one account per role, and
     * a starter approval rule for every action that has none.
     * A developer's machine also gets sample warehouses, stores and SKUs.
     *
     * New accounts get DEFAULT_PASSWORD, or WAREPRO_SEED_PASSWORD from .env when set. Existing
     * accounts keep their password. A server using the default is warned to change it.
     */
    public function run(): void
    {
        Artisan::call('warepro:sync-permissions');

        $customer = Customer::query()->firstOrCreate(
            ['code' => config('warepro.seed.company_code')],
            ['name' => config('warepro.seed.company_name')],
        );

        $this->call(DefaultRolesSeeder::class);
        $this->seedTeam($customer, config('warepro.seed.password') ?: self::DEFAULT_PASSWORD);
        $this->seedStarterApprovalRules($customer);

        if (app()->isLocal()) {
            $this->callWith(SampleDataSeeder::class, ['customer' => $customer]);
        }
    }

    /**
     * One step, no automatic approval, for each action without a rule. Existing rules, on or off,
     * are left alone.
     */
    private function seedStarterApprovalRules(Customer $customer): void
    {
        app(CurrentCustomer::class)->runAs($customer->id, function (): void {
            $approver = Role::query()->where('code', self::STARTER_APPROVER_ROLE)->first();
            if ($approver === null) {
                return;
            }

            $existing = ApprovalRule::query()->pluck('action')->map(fn (ApprovalAction $action) => $action->value)->all();

            foreach (ApprovalAction::cases() as $action) {
                if (! in_array($action->value, $existing, true)) {
                    app(SaveApprovalRule::class)->handle(new ApprovalRule, [
                        'action' => $action->value,
                        'name' => $action->label().' approval',
                        'is_active' => true,
                        'steps' => [['role_id' => $approver->id]],
                    ]);
                    $this->command?->line("  approval rule: {$action->label()} → {$approver->name}");
                }
            }
        });
    }

    private function seedTeam(Customer $customer, ?string $password): void
    {
        if (strlen($password) < 8) {
            $this->command?->warn('Team accounts skipped: WAREPRO_SEED_PASSWORD must be at least 8 characters.');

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

        if (! app()->isLocal() && $password === self::DEFAULT_PASSWORD) {
            $this->command?->warn('New accounts use the default password "password". Change each one before going live.');
        }
    }
}
