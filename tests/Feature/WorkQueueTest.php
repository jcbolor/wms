<?php

use App\Enums\PackageStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\StockRequestStatus;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Receipt;
use App\Models\StockRequest;
use App\Models\Store;
use App\Models\User;

/** The keys in a user's work queue (the bell and the dashboard's "Needs your attention"). */
function queueKeys(User $user): array
{
    return collect(test()->actingAs($user)->getJson('/api/notifications')->assertOk()->json('data.items'))->pluck('key')->all();
}

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->customer);
});

it('asks for a receipt check only from someone other than the person who counted it', function () {
    $counter = userWithPermissions([Permission::ReceivingPerform, Permission::ReceivingCheck], $this->customer);
    $checker = userWithPermissions([Permission::ReceivingCheck], $this->customer);
    asCustomer($this->customer, fn () => Receipt::factory()->for($this->warehouse)->create(['status' => ReceiptStatus::Counted])
        ->forceFill(['received_by' => $counter->id, 'received_at' => now()])->save());

    expect(queueKeys($counter))->not->toContain('to_check')
        ->and(queueKeys($checker))->toContain('to_check');
});

it('asks for a recount only from someone other than the first counter', function () {
    $planner = userWithPermissions([Permission::CountsManage], $this->customer);
    $counter = userWithPermissions([Permission::CountsPerform], $this->customer);
    $other = userWithPermissions([Permission::CountsPerform], $this->customer);
    stockUp($planner, $this->bin, $this->sku, '10');

    $count = $this->actingAs($planner)->postJson('/api/cycle-counts', ['warehouse_id' => $this->warehouse->id, 'location_ids' => [$this->bin->id]])->assertCreated()->json('data');
    expect(queueKeys($counter))->toContain('counts');

    $this->actingAs($counter)->postJson("/api/cycle-counts/{$count['id']}/count", ['lines' => [$count['lines'][0]['id'] => 8]])
        ->assertOk()->assertJsonPath('data.status', 'recount');

    expect(queueKeys($counter))->not->toContain('counts')
        ->and(queueKeys($other))->toContain('counts');
});

it('tells verifiers about sealed boxes, except their own', function () {
    $packer = userWithPermissions([Permission::PackingPerform, Permission::PackingVerify], $this->customer);
    $verifier = userWithPermissions([Permission::PackingVerify], $this->customer);
    asCustomer($this->customer, function () use ($packer) {
        $request = StockRequest::create([
            'warehouse_id' => $this->warehouse->id, 'store_id' => Store::factory()->create()->id, 'request_no' => 'REQ-900001',
            'status' => StockRequestStatus::Picked, 'requested_by' => $packer->id,
        ]);
        Package::create(['stock_request_id' => $request->id, 'package_no' => 'PKG-900001', 'status' => PackageStatus::Sealed, 'packed_by' => $packer->id]);
    });

    expect(queueKeys($packer))->not->toContain('to_verify')
        ->and(queueKeys($verifier))->toContain('to_verify');
});
