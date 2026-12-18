<?php

use App\Enums\Permission;
use App\Models\ApprovalRule;
use App\Models\ApprovalRuleStep;
use App\Models\Customer;
use App\Models\Permission as PermissionModel;
use App\Models\Role;
use App\Models\User;

it('lists roles for people who assign them', function (Permission $permission) {
    $manager = userWithPermissions([$permission]);

    $this->actingAs($manager)->getJson('/api/roles')->assertOk()->assertJsonCount(1, 'data');
})->with([Permission::RolesView, Permission::UsersManage, Permission::ApprovalRulesManage]);

it('returns 403 for the role list without roles or user permissions', function () {
    $this->actingAs(userWithPermissions([Permission::AuditLogView]))->getJson('/api/roles')->assertForbidden();
});

it('creates a role with permissions and a code from its name', function () {
    $admin = userWithPermissions([Permission::RolesManage]);
    $permission = PermissionModel::query()->where('key', Permission::UsersView->value)->firstOrFail();

    $this->actingAs($admin)->postJson('/api/roles', [
        'name' => 'Stock Controller',
        'permission_ids' => [$permission->id],
    ])->assertCreated()
        ->assertJsonPath('data.code', 'stock_controller')
        ->assertJsonPath('data.permission_ids', [$permission->id]);

    $this->assertDatabaseHas('audit_logs', ['event' => 'role.permissions_changed', 'user_id' => $admin->id]);
});

it('refuses a duplicate role name within the customer', function () {
    $admin = userWithPermissions([Permission::RolesManage]);
    asCustomer($admin->customer, fn () => Role::factory()->create(['name' => 'Checker']));

    $this->actingAs($admin)->postJson('/api/roles', ['name' => 'Checker'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'A role with this name already exists.']);
});

it('allows the same role name at another customer', function () {
    asCustomer(Customer::factory()->create(), fn () => Role::factory()->create(['name' => 'Checker']));

    $this->actingAs(userWithPermissions([Permission::RolesManage]))
        ->postJson('/api/roles', ['name' => 'Checker'])
        ->assertCreated();
});

it('returns 404 when editing a role of another customer', function () {
    $foreignRole = asCustomer(Customer::factory()->create(), fn () => Role::factory()->create());

    $this->actingAs(userWithPermissions([Permission::RolesManage]))
        ->putJson("/api/roles/{$foreignRole->id}", ['name' => 'Taken over'])
        ->assertNotFound();
});

it('refuses to delete a role that users hold', function () {
    $admin = userWithPermissions([Permission::RolesManage]);
    $role = asCustomer($admin->customer, fn () => Role::factory()->create());
    User::factory()->for($admin->customer)->create()->roles()->attach($role);

    $this->actingAs($admin)->deleteJson("/api/roles/{$role->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role' => 'Remove this role from its users before deleting it.']);
});

it('refuses to delete a role used in an approval rule', function () {
    $admin = userWithPermissions([Permission::RolesManage]);
    $role = asCustomer($admin->customer, function () {
        $role = Role::factory()->create();
        ApprovalRuleStep::factory()->for(ApprovalRule::factory(), 'rule')->for($role)->create();

        return $role;
    });

    $this->actingAs($admin)->deleteJson("/api/roles/{$role->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('deletes an unused role', function () {
    $admin = userWithPermissions([Permission::RolesManage]);
    $role = asCustomer($admin->customer, fn () => Role::factory()->create());

    $this->actingAs($admin)->deleteJson("/api/roles/{$role->id}")->assertNoContent();

    $this->assertDatabaseMissing('roles', ['id' => $role->id]);
});
