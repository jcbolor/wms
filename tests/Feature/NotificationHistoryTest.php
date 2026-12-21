<?php

use App\Models\Customer;
use App\Models\User;
use App\Notifications\WorkAlert;

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->user = userWithPermissions([], $this->customer);
});

function alertFor(User $user, string $title): void
{
    $user->notifyNow(new WorkAlert($title, 'RCV-000001 · Asia Sports', '/inbound/receipts/1', 'receipt-1'));
}

it('keeps each alert on the person\'s Notifications page, newest first, with an unread count', function () {
    alertFor($this->user, 'Delivery to count');
    $this->travel(1)->minutes();
    alertFor($this->user, 'Delivery to recount');

    $this->actingAs($this->user)->getJson('/api/my-notifications')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Delivery to recount')
        ->assertJsonPath('data.1.title', 'Delivery to count')
        ->assertJsonPath('data.0.path', '/inbound/receipts/1')
        ->assertJsonPath('data.0.read', false)
        ->assertJsonPath('meta.unread', 2);
    $this->actingAs($this->user)->getJson('/api/notifications')->assertJsonPath('data.unread', 2);
});

it('marks one or all as read, and shows only unread when asked', function () {
    alertFor($this->user, 'Box to verify');
    alertFor($this->user, 'Request to pick');
    $first = $this->actingAs($this->user)->getJson('/api/my-notifications')->json('data.0.id');

    $this->actingAs($this->user)->postJson("/api/my-notifications/{$first}/read")->assertNoContent();
    $this->actingAs($this->user)->getJson('/api/my-notifications?unread=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.unread', 1);

    $this->actingAs($this->user)->postJson('/api/my-notifications/read-all')->assertNoContent();
    $this->actingAs($this->user)->getJson('/api/my-notifications')->assertJsonPath('meta.unread', 0);
});

it('never shows or changes someone else\'s notifications', function () {
    alertFor($this->user, 'Box to verify');
    $id = $this->user->notifications()->value('id');
    $other = userWithPermissions([], $this->customer);

    $this->actingAs($other)->getJson('/api/my-notifications')->assertJsonCount(0, 'data');
    $this->actingAs($other)->postJson("/api/my-notifications/{$id}/read")->assertNotFound();
});

it('removes notifications older than the company keeps them', function () {
    $this->customer->update(['settings' => ['notification_history_days' => 30]]);
    alertFor($this->user, 'Old one');
    $this->travel(31)->days();
    alertFor($this->user, 'Recent one');

    $this->artisan('warepro:prune-notifications')->assertSuccessful();

    expect($this->user->notifications()->pluck('data')->pluck('title')->all())->toBe(['Recent one']);
});
