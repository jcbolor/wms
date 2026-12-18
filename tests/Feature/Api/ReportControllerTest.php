<?php

use App\Enums\Permission;
use App\Models\Location;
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
