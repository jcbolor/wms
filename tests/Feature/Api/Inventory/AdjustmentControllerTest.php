<?php

use App\Enums\ApprovalAction;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Models\AdjustmentReason;
use App\Models\StockBalance;

beforeEach(function () {
    $this->staff = userWithPermissions([Permission::AdjustmentsRequest]);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->staff->customer);
    $this->reason = asCustomer($this->staff->customer, fn () => AdjustmentReason::factory()->create());
    approvalRule($this->staff->customer, ApprovalAction::InventoryAdjustment);
});

function balance(int $locationId, StockStatus $status = StockStatus::Available): string
{
    return asCustomer(test()->staff->customer, fn () => (string) (StockBalance::query()->where('location_id', $locationId)->where('stock_status', $status)->value('quantity') ?? '0.0000'));
}

it('removes lost stock once approved', function () {
    stockUp($this->staff, $this->bin, $this->sku, '10');

    $this->actingAs($this->staff)->postJson('/api/adjustments', [
        'kind' => 'quantity', 'location_id' => $this->bin->id, 'sku_id' => $this->sku->id, 'quantity' => -3, 'reason_id' => $this->reason->id,
    ])->assertCreated()->assertJsonPath('data.status', 'completed');

    expect(balance($this->bin->id))->toBe('7.0000');
});

it('releases stock from quarantine with a status change', function () {
    $dock = asCustomer($this->staff->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Dock));
    stockUp($this->staff, $dock, $this->sku, '2', StockStatus::Quarantine);

    $this->actingAs($this->staff)->postJson('/api/adjustments', [
        'kind' => 'status', 'location_id' => $dock->id, 'sku_id' => $this->sku->id, 'quantity' => 2,
        'from_status' => 'quarantine', 'to_status' => 'available', 'reason_id' => $this->reason->id,
    ])->assertCreated();

    expect(balance($dock->id, StockStatus::Quarantine))->toBe('0.0000')
        ->and(balance($dock->id))->toBe('2.0000');
});

it('refuses to remove more than the bin holds', function () {
    stockUp($this->staff, $this->bin, $this->sku, '2');

    $this->actingAs($this->staff)->postJson('/api/adjustments', [
        'kind' => 'quantity', 'location_id' => $this->bin->id, 'sku_id' => $this->sku->id, 'quantity' => -3, 'reason_id' => $this->reason->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['quantity' => 'Only 2 can be removed from A-01-01.']);
});

it('requires a reason', function () {
    $this->actingAs($this->staff)->postJson('/api/adjustments', [
        'kind' => 'quantity', 'location_id' => $this->bin->id, 'sku_id' => $this->sku->id, 'quantity' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('reason_id');
});
