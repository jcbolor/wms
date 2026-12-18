<?php

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Permission as PermissionModel;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
