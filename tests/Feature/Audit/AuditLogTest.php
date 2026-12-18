<?php

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;

it('records changes with old and new values, leaving out secrets', function () {
    $user = User::factory()->create(['name' => 'Before']);

    $user->update(['name' => 'After', 'password' => 'a-new-password']);

    $entry = AuditLog::withoutGlobalScopes()->where('event', 'user.updated')->sole();

    expect($entry->old_values)->toBe(['name' => 'Before'])
        ->and($entry->new_values)->toBe(['name' => 'After'])
        ->and($entry->customer_id)->toBe($user->customer_id);
});

it('records sign-in, failed sign-in and sign-out', function () {
    $user = User::factory()->create();

    $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    $this->postJson('/login', ['email' => $user->email, 'password' => 'password']);
    $this->postJson('/logout');

    expect(AuditLog::withoutGlobalScopes()->where('user_id', $user->id)->orderBy('id')->pluck('event')->all())
        ->toBe(['auth.failed', 'auth.login', 'auth.logout'])
        ->and($user->fresh()->last_login_at)->not->toBeNull();
});

it('refuses to change or delete an entry', function (string $operation) {
    $customer = Customer::factory()->create();
    $entry = app(AuditLogger::class)->record('test.event', $customer->id);

    asCustomer($customer, fn () => $operation === 'update' ? $entry->update(['event' => 'tampered']) : $entry->delete());
})->with(['update', 'delete'])->throws(LogicException::class);

it('lists only the current customer\'s entries, newest first', function () {
    $viewer = userWithPermissions([Permission::AuditLogView]);
    $logger = app(AuditLogger::class);
    $logger->record('test.first', $viewer->customer_id);
    $logger->record('test.second', $viewer->customer_id);
    $logger->record('test.elsewhere', Customer::factory()->create()->id);

    $events = $this->actingAs($viewer)->getJson('/api/audit-log?per_page=10')->assertOk()->json('data.*.event');

    expect($events)->toContain('test.first', 'test.second')
        ->not->toContain('test.elsewhere')
        ->and(array_search('test.second', $events))->toBeLessThan(array_search('test.first', $events));
});

it('filters entries by event', function () {
    $viewer = userWithPermissions([Permission::AuditLogView]);
    app(AuditLogger::class)->record('test.wanted', $viewer->customer_id);

    $this->actingAs($viewer)->getJson('/api/audit-log?event=test.wanted')
        ->assertOk()
        ->assertJsonPath('data.*.event', ['test.wanted']);
});

it('returns 403 without permission to view the audit log', function () {
    $this->actingAs(userWithPermissions([Permission::UsersView]))->getJson('/api/audit-log')->assertForbidden();
});
