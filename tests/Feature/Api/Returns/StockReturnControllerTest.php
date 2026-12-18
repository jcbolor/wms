<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Models\StockBalance;
use App\Models\Store;

beforeEach(function () {
    $this->staff = userWithPermissions([Permission::ReturnsReceive]);
    ['warehouse' => $this->warehouse, 'sku' => $this->sku] = stockSetup($this->staff->customer);
    $this->store = asCustomer($this->staff->customer, fn () => Store::factory()->create());
    $this->dock = asCustomer($this->staff->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Dock));
    approvalRule($this->staff->customer, ApprovalAction::ReturnDisposition);
});

function dockQty(StockStatus $status): string
{
    return asCustomer(test()->staff->customer, fn () => (string) (StockBalance::query()->where('location_id', test()->dock->id)->where('stock_status', $status)->value('quantity') ?? '0.0000'));
}

it('receives returns into quarantine, then restocks and writes off as decided', function () {
    $return = $this->actingAs($this->staff)->postJson('/api/returns', [
        'warehouse_id' => $this->warehouse->id,
        'store_id' => $this->store->id,
        'lines' => [['sku_id' => $this->sku->id, 'quantity' => 3, 'condition_note' => 'Unopened'], ['sku_id' => $this->sku->id, 'quantity' => 1, 'condition_note' => 'Scratched']],
    ])->assertCreated()->assertJsonPath('data.status', 'awaiting_disposition')->json('data');

    expect(dockQty(StockStatus::Quarantine))->toBe('4.0000');

    [$good, $bad] = $return['lines'];
    $this->postJson("/api/returns/{$return['id']}/disposition", ['dispositions' => [$good['id'] => 'restock', $bad['id'] => 'write_off']])
        ->assertOk()->assertJsonPath('data.status', 'completed');

    expect(dockQty(StockStatus::Quarantine))->toBe('0.0000')
        ->and(dockQty(StockStatus::Available))->toBe('3.0000');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('requires a disposition for every line', function () {
    $return = $this->actingAs($this->staff)->postJson('/api/returns', [
        'warehouse_id' => $this->warehouse->id, 'store_id' => $this->store->id,
        'lines' => [['sku_id' => $this->sku->id, 'quantity' => 1], ['sku_id' => $this->sku->id, 'quantity' => 1]],
    ])->json('data');

    $this->postJson("/api/returns/{$return['id']}/disposition", ['dispositions' => [$return['lines'][0]['id'] => 'restock']])
        ->assertUnprocessable()->assertJsonValidationErrors(['lines' => 'Choose what happens to every line.']);
});

it('returns 403 to someone who cannot receive returns', function () {
    $this->actingAs(userWithPermissions([Permission::StockView], $this->staff->customer))->postJson('/api/returns', [])->assertForbidden();
});
