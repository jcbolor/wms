<?php

use App\Enums\Permission;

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

it('shows dashboard tiles only for work the user can do', function () {
    $tiles = $this->actingAs($this->viewer)->getJson('/api/dashboard')->assertOk()->json('data.tiles.*.key');

    expect($tiles)->toBe(['approvals']);
});
