<?php

use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Models\Customer;
use App\Models\Receipt;
use App\Models\User;
use App\Notifications\ApprovalWaiting;
use App\Notifications\WorkAlert;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;

function onPhone(User $user): User
{
    $user->updatePushSubscription('https://push.example.test/'.$user->id, 'public-key', 'auth-token');

    return $user;
}

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    ['warehouse' => $this->warehouse] = stockSetup($this->customer);
});

it('saves and removes a device for the signed-in person', function () {
    config(['webpush.vapid.public_key' => 'the-public-key']);
    $user = userWithPermissions([], $this->customer);

    $this->actingAs($user)->getJson('/api/push/key')->assertOk()->assertJsonPath('data.public_key', 'the-public-key');
    $this->actingAs($user)->postJson('/api/push/subscriptions', [
        'endpoint' => 'https://push.example.test/device-1',
        'keys' => ['p256dh' => 'public-key', 'auth' => 'auth-token'],
    ])->assertNoContent();
    expect($user->pushSubscriptions()->count())->toBe(1);

    $this->actingAs($user)->deleteJson('/api/push/subscriptions', ['endpoint' => 'https://push.example.test/device-1'])->assertNoContent();
    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('refuses devices to someone signed out', function () {
    $this->postJson('/api/push/subscriptions', ['endpoint' => 'https://push.example.test/x'])->assertUnauthorized();
});

it('pushes to devices whether or not the company sends email, and sends nothing while paused', function () {
    $withPhone = onPhone(userWithPermissions([], $this->customer));
    $withoutPhone = userWithPermissions([], $this->customer);
    $alert = fn (bool $email) => new ApprovalWaiting('Bin transfer', 'TRF-000001 · 5 × SKU', 'Sam', 'Warehouse Manager', email: $email);

    expect($alert(true)->via($withPhone))->toBe(['mail', WebPushChannel::class])
        ->and($alert(false)->via($withPhone))->toBe([WebPushChannel::class])
        ->and($alert(false)->via($withoutPhone))->toBe([])
        ->and($alert(true)->toWebPush($withPhone, null)->toArray())->toMatchArray(['title' => 'Approval needed: bin transfer', 'data' => ['url' => url('/approvals')]]);

    config(['warepro.notifications_paused' => true]);
    expect($alert(true)->via($withPhone))->toBe([]);
});

it('alerts the people who count deliveries when one arrives, but not whoever created it', function () {
    Notification::fake();
    $creator = onPhone(userWithPermissions([Permission::ReceivingPerform], $this->customer));
    $counter = onPhone(userWithPermissions([Permission::ReceivingPerform], $this->customer));
    $noPhone = userWithPermissions([Permission::ReceivingPerform], $this->customer);
    $requestor = onPhone(userWithPermissions([Permission::StockRequestsCreate], $this->customer));

    $this->actingAs($creator);
    asCustomer($this->customer, fn () => Receipt::factory()->for($this->warehouse)->create(['status' => ReceiptStatus::Draft]));

    Notification::assertSentTo($counter, WorkAlert::class, fn (WorkAlert $alert) => $alert->title === 'Delivery to count');
    Notification::assertNotSentTo([$creator, $noPhone, $requestor], WorkAlert::class);
});

it('asks someone other than the counter to recount a delivery', function () {
    Notification::fake();
    $counter = onPhone(userWithPermissions([Permission::ReceivingCheck], $this->customer));
    $checker = onPhone(userWithPermissions([Permission::ReceivingCheck], $this->customer));

    asCustomer($this->customer, fn () => Receipt::factory()->for($this->warehouse)->create(['status' => ReceiptStatus::Counted, 'received_by' => $counter->id]));

    Notification::assertSentTo($checker, WorkAlert::class, fn (WorkAlert $alert) => $alert->title === 'Delivery to recount');
    Notification::assertNotSentTo($counter, WorkAlert::class);
});
