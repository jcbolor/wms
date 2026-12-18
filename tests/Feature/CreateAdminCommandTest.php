<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates the company, its default roles and an administrator', function () {
    $this->artisan('warepro:create-admin', ['--company' => 'acme', '--company-name' => 'Acme Retail', '--name' => 'Ana Admin', '--email' => 'Ana@Acme.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'a-strong-password')
        ->assertSuccessful();

    $customer = Customer::query()->where('code', 'ACME')->firstOrFail();
    $user = User::query()->where('email', 'ana@acme.test')->firstOrFail();

    expect($user->customer_id)->toBe($customer->id)
        ->and(Hash::check('a-strong-password', $user->password))->toBeTrue()
        ->and(asCustomer($customer, fn () => $user->roles()->pluck('code')->all()))->toBe(['administrator'])
        ->and($user->can('users.manage'))->toBeTrue();
});

it('resets the password of an existing user and keeps their other roles', function () {
    $this->artisan('warepro:create-admin', ['--company' => 'ACME', '--company-name' => 'Acme Retail', '--name' => 'Ana Admin', '--email' => 'ana@acme.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'first-password')
        ->assertSuccessful();

    $this->artisan('warepro:create-admin', ['--company' => 'ACME', '--email' => 'ana@acme.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'second-password')
        ->assertSuccessful();

    $user = User::query()->where('email', 'ana@acme.test')->sole();
    expect(Hash::check('second-password', $user->password))->toBeTrue()
        ->and(asCustomer($user->customer, fn () => AuditLog::query()->where('event', 'auth.password_reset')->count()))->toBe(1);
});

it('refuses a short password and an email that belongs to another company', function () {
    $this->artisan('warepro:create-admin', ['--company' => 'ACME', '--company-name' => 'Acme Retail', '--name' => 'Ana Admin', '--email' => 'ana@acme.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'short')
        ->assertFailed();

    $other = User::factory()->create(['email' => 'taken@other.test']);
    $this->artisan('warepro:create-admin', ['--company' => 'ACME', '--company-name' => 'Acme Retail', '--email' => 'taken@other.test'])
        ->expectsQuestion('Password (at least 8 characters)', 'a-strong-password')
        ->assertFailed();

    expect(User::query()->where('email', 'ana@acme.test')->exists())->toBeFalse()
        ->and($other->fresh()->customer_id)->not->toBe(Customer::query()->where('code', 'ACME')->value('id'));
});
