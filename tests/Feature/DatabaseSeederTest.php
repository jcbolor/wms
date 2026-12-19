<?php

use App\Enums\ApprovalAction;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

/** Production asks "Are you sure?" before seeding; --force answers it, as on the server. */
function seedOnServer(): void
{
    test()->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
}

it('seeds one test user per role on a developer machine', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class); // running it again changes nothing

    $users = asCustomer(Customer::query()->where('code', '88PB')->sole(), fn () => User::query()->with('roles')->orderBy('email')->get());
    expect($users->mapWithKeys(fn (User $user) => [$user->email => $user->roles->pluck('code')->all()])->all())->toBe([
        'admin@warepro.com' => ['administrator'],
        'leader@warepro.com' => ['team_leader'],
        'manager@warepro.com' => ['warehouse_manager'],
        'requestor@warepro.com' => ['requestor'],
        'staff@warepro.com' => ['warehouse_staff'],
    ])->and($users->every(fn (User $user) => $user->is_active && Hash::check('password', $user->password)))->toBeTrue();
});

it('gives new accounts on a server the default password, with a warning, when none is set', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['warepro.seed.password' => null]);

    test()->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])
        ->expectsOutputToContain('Change each one before going live')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(5)
        ->and(User::query()->get()->every(fn (User $user) => Hash::check('password', $user->password)))->toBeTrue();
});

it('creates the team accounts on a server with the password from .env, and no sample data', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['warepro.seed.password' => 'server-only-secret']);

    seedOnServer();

    $customer = Customer::query()->where('code', '88PB')->sole();
    expect(User::query()->count())->toBe(5)
        ->and(User::query()->get()->every(fn (User $user) => Hash::check('server-only-secret', $user->password)))->toBeTrue()
        ->and(asCustomer($customer, fn () => Warehouse::query()->count()))->toBe(0);
});

it('leaves alone an account that belongs to another company', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['warepro.seed.password' => 'server-only-secret']);
    $other = User::factory()->create(['email' => 'manager@warepro.com']);

    seedOnServer();

    expect($other->fresh()->customer_id)->toBe($other->customer_id)
        ->and(Hash::check('server-only-secret', $other->fresh()->password))->toBeFalse();
});

it('gives every action a starter approval rule once, leaving existing rules alone', function () {
    seedOnServer();
    $company = Customer::query()->where('code', config('warepro.seed.company_code'))->sole();
    asCustomer($company, fn () => ApprovalRule::query()->where('action', ApprovalAction::BinTransfer)->update(['is_active' => false]));

    seedOnServer();

    $rules = asCustomer($company, fn () => ApprovalRule::query()->with('steps.role')->get());
    expect($rules)->toHaveCount(count(ApprovalAction::cases()))
        ->and($rules->firstWhere('action', ApprovalAction::BinTransfer)->is_active)->toBeFalse()
        ->and($rules->flatMap->steps->pluck('role.code')->unique()->values()->all())->toBe(['warehouse_manager']);
});
