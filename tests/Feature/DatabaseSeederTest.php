<?php

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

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

it('seeds no users on a server', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);
});
