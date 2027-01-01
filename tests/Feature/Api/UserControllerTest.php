<?php

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;

it('returns 401 when not signed in', function () {
    $this->getJson('/api/users')->assertUnauthorized();
});

it('returns 403 to users without permission to view users', function () {
    $this->actingAs(userWithPermissions([]))->getJson('/api/users')->assertForbidden();
});

it('lists only the current customer\'s users', function () {
    $viewer = userWithPermissions([Permission::UsersView]);
    $colleague = User::factory()->for($viewer->customer)->create(['name' => 'Ana Colleague']);
    User::factory()->create(['name' => 'Other Customer User']);

    $response = $this->actingAs($viewer)->getJson('/api/users')->assertOk();

    expect($response->json('data.*.id'))->toEqualCanonicalizing([$viewer->id, $colleague->id]);
});

it('filters users by search, status and role', function () {
    $viewer = userWithPermissions([Permission::UsersView]);
    $customer = $viewer->customer;
    $picker = User::factory()->for($customer)->create(['name' => 'Pia Picker']);
    User::factory()->for($customer)->inactive()->create(['name' => 'Pia Former']);
    $role = asCustomer($customer, fn () => Role::factory()->create());
    $picker->roles()->attach($role);

    $this->actingAs($viewer)->getJson('/api/users?search=pia&status=active')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$picker->id]);

    $this->getJson("/api/users?role_id={$role->id}")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$picker->id]);
});

it('finds users by the start of their name, email or any word of their name', function () {
    $viewer = userWithPermissions([Permission::UsersView]);
    $picker = User::factory()->for($viewer->customer)->create(['name' => 'Pia Santos-Picker', 'email' => 'floor.lead@example.test']);
    User::factory()->create(['name' => 'Pia Outsider']);
    $this->actingAs($viewer);

    foreach (['pia', 'santos', 'picker', 'pick pia', 'floor.lead'] as $typed) {
        $this->getJson('/api/users?search='.urlencode($typed))->assertOk()->assertJsonPath('data.*.id', [$picker->id]);
    }

    foreach (['icker', 'lead', '%'] as $typed) {
        $this->getJson('/api/users?search='.urlencode($typed))->assertOk()->assertJsonPath('data', []);
    }
});

it('returns 404 for a user of another customer', function () {
    $viewer = userWithPermissions([Permission::UsersView]);
    $outsider = User::factory()->create();

    $this->actingAs($viewer)->getJson("/api/users/{$outsider->id}")->assertNotFound();
});

it('returns 403 when a viewer tries to add a user', function () {
    $this->actingAs(userWithPermissions([Permission::UsersView]))
        ->postJson('/api/users', [])
        ->assertForbidden();
});

it('requires name, email and password to add a user', function () {
    $this->actingAs(userWithPermissions([Permission::UsersManage]))
        ->postJson('/api/users', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'password']);
});

it('refuses roles that belong to another customer', function () {
    $manager = userWithPermissions([Permission::UsersManage]);
    $foreignRole = asCustomer(Customer::factory()->create(), fn () => Role::factory()->create());

    $this->actingAs($manager)->postJson('/api/users', [
        'name' => 'New Picker',
        'email' => 'picker@example.com',
        'password' => 'a-long-password',
        'role_ids' => [$foreignRole->id],
    ])->assertUnprocessable()->assertJsonValidationErrors(['role_ids.0' => 'One of the selected roles does not exist.']);
});

it('adds a user to the current customer with roles and audits it', function () {
    $manager = userWithPermissions([Permission::UsersManage]);
    $role = asCustomer($manager->customer, fn () => Role::factory()->create(['code' => 'picker']));

    $response = $this->actingAs($manager)->postJson('/api/users', [
        'name' => 'New Picker',
        'email' => 'picker@example.com',
        'password' => 'a-long-password',
        'role_ids' => [$role->id],
    ])->assertCreated()->assertJsonPath('data.roles.0.id', $role->id);

    $user = User::findOrFail($response->json('data.id'));

    expect($user->customer_id)->toBe($manager->customer_id)
        ->and($user->is_active)->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'auditable_id' => $user->id, 'user_id' => $manager->id]);
    $this->assertDatabaseHas('audit_logs', ['event' => 'user.roles_changed', 'auditable_id' => $user->id]);
});

it('keeps the password when an update leaves it out', function () {
    $manager = userWithPermissions([Permission::UsersManage]);
    $user = User::factory()->for($manager->customer)->create();
    $hash = $user->password;

    $this->actingAs($manager)->putJson("/api/users/{$user->id}", ['name' => 'Renamed'])->assertOk();

    expect($user->fresh())->name->toBe('Renamed')->password->toBe($hash);
});

it('does not let users deactivate themselves', function () {
    $manager = userWithPermissions([Permission::UsersManage]);

    $this->actingAs($manager)->putJson("/api/users/{$manager->id}", ['is_active' => false])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_active' => 'You cannot deactivate your own account.']);
});

it('returns 404 when updating a user of another customer', function () {
    $manager = userWithPermissions([Permission::UsersManage]);
    $outsider = User::factory()->create();

    $this->actingAs($manager)->putJson("/api/users/{$outsider->id}", ['name' => 'Hijacked'])->assertNotFound();

    expect($outsider->fresh()->name)->not->toBe('Hijacked');
});

it('blocks sign-in for a deactivated user', function () {
    $user = User::factory()->inactive()->create();

    $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();

    $this->assertGuest();
});
