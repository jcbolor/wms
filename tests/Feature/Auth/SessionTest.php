<?php

use App\Models\Customer;
use App\Models\User;

it('signs in with valid credentials and returns the user with their customer', function () {
    $user = User::factory()->create();

    $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertNoContent();

    $this->assertAuthenticatedAs($user);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.customer.id', $user->customer_id);
});

it('rejects a wrong password', function () {
    $user = User::factory()->create();

    $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertGuest();
});

it('blocks sign-in for users of an inactive customer', function () {
    $user = User::factory()->for(Customer::factory()->inactive())->create();

    $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable();

    $this->assertGuest();
});

it('locks out after five failed attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable();

    $this->assertGuest();
});

it('signs out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/logout')->assertNoContent();

    $this->assertGuest('web');
});

it('requires sign-in for the API', function () {
    $this->getJson('/api/user')->assertUnauthorized();
});

it('refuses API access once the customer is deactivated', function () {
    $user = User::factory()->create();
    $user->customer->update(['is_active' => false]);

    $this->actingAs($user)->getJson('/api/user')->assertForbidden();
});
