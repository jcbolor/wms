<?php

use App\Enums\CycleCountStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Models\CycleCount;
use App\Models\Location;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Sku;

beforeEach(function () {
    $this->viewer = userWithPermissions([Permission::ReportsView]);
    ['bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->viewer->customer);
    stockUp($this->viewer, $this->bin, $this->sku, '12');
});

it('reports stock on hand per SKU and per bin', function () {
    $this->actingAs($this->viewer)->getJson('/api/reports/stock-on-hand')
        ->assertOk()
        ->assertJsonPath('data.0.sku', $this->sku->code)
        ->assertJsonPath('data.0.on_hand', '12')
        ->assertJsonPath('data.0.can_promise', '12')
        ->assertJsonMissingPath('data.0.value');

    $this->getJson('/api/reports/stock-on-hand?group=bin')->assertOk()->assertJsonPath('data.0.location', 'A-01-01');
});

it('shows stock value only to people who may see costs', function () {
    $finance = userWithPermissions([Permission::ReportsView, Permission::CostsView], $this->viewer->customer);

    $this->actingAs($finance)->getJson('/api/reports/stock-on-hand')->assertOk()->assertJsonPath('data.0.value', null);
});

it('lists movements at real locations only', function () {
    $this->actingAs($this->viewer)->getJson('/api/reports/movements')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'Opening balance');
});

it('returns 403 for an export without the export permission', function () {
    $this->actingAs($this->viewer)->get('/api/reports/stock-on-hand?export=1', ['Accept' => 'application/json'])->assertForbidden();
});

it('exports to Excel with the export permission', function () {
    $exporter = userWithPermissions([Permission::ReportsView, Permission::ReportsExport], $this->viewer->customer);

    $this->actingAs($exporter)->get('/api/reports/stock-on-hand?export=1')->assertOk()->assertDownload();
});

it('lists discrepancies', function () {
    $this->actingAs($this->viewer)->getJson('/api/reports/discrepancies')->assertOk()->assertJsonCount(0, 'data');
});

it('pages stock on hand by bin in bin and SKU order, across page boundaries', function () {
    $customer = $this->viewer->customer;
    $warehouse = $this->bin->warehouse;
    [$bins, $skus] = asCustomer($customer, fn () => [
        collect(['A-01-02', 'B-01-01', 'C-01-01'])->map(fn ($code) => Location::factory()->for($warehouse)->create(['code' => $code])),
        collect(['SKU-B', 'SKU-C', 'SKU-D', 'SKU-E'])->map(fn ($code) => Sku::factory()->create(['code' => $code])),
    ]);
    foreach ($bins as $bin) {
        foreach ($skus as $sku) {
            stockUp($this->viewer, $bin, $sku, '2');
        }
    }
    $this->actingAs($this->viewer);
    $pages = collect([1, 2, 3])->map(fn ($page) => collect($this->getJson("/api/reports/stock-on-hand?group=bin&per_page=10&page={$page}")->assertOk()->assertJsonPath('meta.total', 13)->json('data'))
        ->map(fn ($row) => "{$row['location']} {$row['sku']}")->all());

    // Page 1 ends inside bin C-01-01; page 2 carries on in that bin.
    expect($pages[0])->toBe([
        'A-01-01 '.$this->sku->code, 'A-01-02 SKU-B', 'A-01-02 SKU-C', 'A-01-02 SKU-D', 'A-01-02 SKU-E',
        'B-01-01 SKU-B', 'B-01-01 SKU-C', 'B-01-01 SKU-D', 'B-01-01 SKU-E', 'C-01-01 SKU-B',
    ])->and($pages[1])->toBe(['C-01-01 SKU-C', 'C-01-01 SKU-D', 'C-01-01 SKU-E'])
        ->and($pages[2])->toBe([]);
});

it('adds up each SKU across bins, sorted by code, and filters by search', function () {
    $other = asCustomer($this->viewer->customer, fn () => Location::factory()->for($this->bin->warehouse)->create(['code' => 'Z-09-09']));
    stockUp($this->viewer, $other, $this->sku, '5');
    $extra = asCustomer($this->viewer->customer, fn () => Sku::factory()->create(['code' => 'AAA-FIRST']));
    stockUp($this->viewer, $other, $extra, '3');
    $this->actingAs($this->viewer);

    $rows = $this->getJson('/api/reports/stock-on-hand')->assertOk()->assertJsonPath('meta.total', 2)->json('data');
    expect(collect($rows)->pluck('on_hand', 'sku')->all())->toBe(['AAA-FIRST' => '3', $this->sku->code => '17']);

    $this->getJson('/api/reports/stock-on-hand?search=aaa')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.sku', 'AAA-FIRST');
});

it('finds stock on hand by the start of a SKU code, product name or any word in them', function () {
    $product = asCustomer($this->viewer->customer, fn () => Product::factory()->create(['name' => 'Sport Sunglasses']));
    $extra = asCustomer($this->viewer->customer, fn () => Sku::factory()->for($product)->create(['code' => 'ZZZ-EYE-BLK']));
    stockUp($this->viewer, $this->bin, $extra, '3');
    $this->actingAs($this->viewer);

    foreach (['zzz', 'eye', 'blk zzz', 'sport', 'sunglasses'] as $typed) {
        foreach (['sku', 'bin'] as $group) {
            $this->getJson('/api/reports/stock-on-hand?group='.$group.'&search='.urlencode($typed))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.sku', 'ZZZ-EYE-BLK');
        }
    }

    foreach (['unglasses', 'ye', '%'] as $typed) {
        $this->getJson('/api/reports/stock-on-hand?search='.urlencode($typed))->assertOk()->assertJsonPath('meta.total', 0);
    }
});

it('lists only the receiving and count lines with a difference, newest first', function () {
    asCustomer($this->viewer->customer, function () {
        $line = ['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id];

        $this->travelTo('2026-03-02 09:00:00');
        $completed = Receipt::factory()->create(['warehouse_id' => $this->bin->warehouse_id, 'receipt_no' => 'RCV-000001', 'status' => ReceiptStatus::Completed]);
        $completed->lines()->create([...$line, 'expected_quantity' => '10', 'received_quantity' => '10']);
        $completed->lines()->create([...$line, 'expected_quantity' => '10', 'received_quantity' => '8']);

        // Still being counted: not a recorded difference yet.
        $draft = Receipt::factory()->create(['warehouse_id' => $this->bin->warehouse_id, 'status' => ReceiptStatus::Draft]);
        $draft->lines()->create([...$line, 'expected_quantity' => '10', 'received_quantity' => '1']);

        $this->travelTo('2026-03-03 09:00:00');
        $count = CycleCount::create(['warehouse_id' => $this->bin->warehouse_id, 'count_no' => 'CNT-000001', 'status' => CycleCountStatus::Posted, 'created_by' => $this->viewer->id]);
        $count->lines()->create(['location_id' => $this->bin->id, 'sku_id' => $this->sku->id, 'system_quantity' => '12', 'counted_quantity' => '12']);
        $count->lines()->create(['location_id' => $this->bin->id, 'sku_id' => $this->sku->id, 'system_quantity' => '12', 'counted_quantity' => '9', 'recount_quantity' => '11']);
    });

    $this->actingAs($this->viewer)->getJson('/api/reports/discrepancies')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.kind', 'Cycle count')
        ->assertJsonPath('data.0.document', 'CNT-000001')
        ->assertJsonPath('data.0.expected', '12')
        ->assertJsonPath('data.0.actual', '11')
        ->assertJsonPath('data.0.difference', '-1')
        ->assertJsonPath('data.1.kind', 'Receiving')
        ->assertJsonPath('data.1.document', 'RCV-000001')
        ->assertJsonPath('data.1.expected', '10')
        ->assertJsonPath('data.1.actual', '8')
        ->assertJsonPath('data.1.difference', '-2');
});

it('pages discrepancies, with the total of all of them', function () {
    asCustomer($this->viewer->customer, function () {
        $receipt = Receipt::factory()->create(['warehouse_id' => $this->bin->warehouse_id, 'status' => ReceiptStatus::Completed]);
        foreach (range(1, 11) as $short) {
            $receipt->lines()->create(['sku_id' => $this->sku->id, 'uom_id' => $this->sku->base_uom_id, 'expected_quantity' => '20', 'received_quantity' => (string) (20 - $short)]);
        }
    });

    $this->actingAs($this->viewer)->getJson('/api/reports/discrepancies?per_page=10&page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 11)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.difference', '-1');
});

it('keeps the movements total for the configured time, then counts again', function () {
    config(['warepro.cache.report_total_seconds' => 60]);
    $this->actingAs($this->viewer)->getJson('/api/reports/movements')->assertOk()->assertJsonPath('meta.total', 1);

    stockUp($this->viewer, $this->bin, $this->sku, '3');

    $this->actingAs($this->viewer)->getJson('/api/reports/movements')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(2, 'data');

    $this->travel(61)->seconds();

    $this->getJson('/api/reports/movements')->assertOk()->assertJsonPath('meta.total', 2);
});
