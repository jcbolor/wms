<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Gate;

test('a role grants exactly the permissions given to it', function (Permission $granted) {
    $user = userWithPermissions([$granted]);

    foreach (Permission::cases() as $permission) {
        expect(Gate::forUser($user)->allows($permission->value))
            ->toBe($permission === $granted, "{$permission->value} when holding {$granted->value}");
    }
})->with(Permission::cases());

it('grants nothing to a user without roles', function () {
    $user = userWithPermissions([]);

    expect(collect(Permission::cases())->contains(fn (Permission $permission) => Gate::forUser($user)->allows($permission->value)))->toBeFalse();
});

it('includes the signed-in user\'s permissions in the session user', function () {
    $user = userWithPermissions([Permission::UsersView, Permission::AuditLogView]);

    $this->actingAs($user)->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.permissions', [Permission::AuditLogView->value, Permission::UsersView->value]);
});
