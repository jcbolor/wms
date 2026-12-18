<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Permission as PermissionModel;
use App\Models\Role;
use App\Models\Sku;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\StockPoster;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Run code as a customer, the way a signed-in request would.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function asCustomer(Customer $customer, callable $callback): mixed
{
    return app(CurrentCustomer::class)->runAs($customer->id, $callback);
}

/**
 * Create a user holding exactly the given permissions through one role.
 *
 * @param  list<Permission>  $permissions
 */
function userWithPermissions(array $permissions, ?Customer $customer = null): User
{
    Artisan::call('warepro:sync-permissions');

    $customer ??= Customer::factory()->create();
    $user = User::factory()->for($customer)->create();

    asCustomer($customer, function () use ($user, $permissions): void {
        $role = Role::factory()->create();
        $role->permissions()->sync(
            PermissionModel::query()->whereIn('key', array_map(fn (Permission $permission) => $permission->value, $permissions))->pluck('id'),
        );
        $user->roles()->attach($role);
    });

    return $user;
}

/**
 * A warehouse with one bin and one SKU, for stock tests.
 *
 * @return array{warehouse: Warehouse, bin: Location, sku: Sku}
 */
function stockSetup(Customer $customer): array
{
    return asCustomer($customer, function () {
        $warehouse = Warehouse::factory()->create();

        return [
            'warehouse' => $warehouse,
            'bin' => Location::factory()->for($warehouse)->create(['code' => 'A-01-01']),
            'sku' => Sku::factory()->create(),
        ];
    });
}

/**
 * Put stock into a location as an opening balance, posted by the given user.
 */
function stockUp(User $user, Location $location, Sku $sku, string $quantity, StockStatus $status = StockStatus::Available, ?int $lotId = null): void
{
    test()->actingAs($user);

    asCustomer($user->customer, function () use ($location, $sku, $quantity, $status, $lotId) {
        $line = new LedgerLine($location, $sku->id, $quantity, $status, $lotId);

        app(StockPoster::class)->post(
            StockTransactionType::OpeningBalance,
            $location->warehouse,
            [$line, $line->opposite($location->warehouse->locationOfKind(LocationKind::Adjustment))],
            (string) Str::uuid(),
        );
    });
}

/**
 * An approval rule for an action: approved automatically when no role is given,
 * otherwise one step approved by that role.
 */
function approvalRule(Customer $customer, ApprovalAction $action, ?Role $approver = null): ApprovalRule
{
    return asCustomer($customer, function () use ($action, $approver) {
        $rule = ApprovalRule::factory()->create([
            'action' => $action,
            'auto_approve_max_quantity' => $approver ? null : '999999',
        ]);
        $rule->steps()->create(['sequence' => 1, 'role_id' => ($approver ?? Role::factory()->create())->id]);

        return $rule;
    });
}
