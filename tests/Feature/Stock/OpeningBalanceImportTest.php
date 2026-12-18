<?php

use App\Enums\Permission;
use App\Models\StockBalance;
use App\Support\Exports\ArrayExport;
use App\Support\Imports\OpeningBalanceImport;
use App\Support\Stock\StockPoster;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

function openingSheet(array $rows): UploadedFile
{
    $headings = (new OpeningBalanceImport(app(StockPoster::class)))->headings();

    return UploadedFile::fake()->createWithContent('opening.xlsx', Excel::raw(new ArrayExport($headings, $rows), ExcelType::XLSX));
}

beforeEach(function () {
    $this->importer = userWithPermissions([Permission::ImportsRun]);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->importer->customer);
});

it('posts opening stock per bin as one balanced transaction', function () {
    $this->actingAs($this->importer)->post('/api/imports/opening_balances', [
        'file' => openingSheet([[$this->warehouse->code, 'A-01-01', $this->sku->code, 24, '', '', 150]]),
        'commit' => true,
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.committed', true);

    expect(asCustomer($this->importer->customer, fn () => (string) StockBalance::query()->where('location_id', $this->bin->id)->value('quantity')))->toBe('24.0000');
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('refuses opening balances for a warehouse that already has stock', function () {
    stockUp($this->importer, $this->bin, $this->sku, '5');

    $this->actingAs($this->importer)->post('/api/imports/opening_balances', [
        'file' => openingSheet([[$this->warehouse->code, 'A-01-01', $this->sku->code, 24, '', '', '']]),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.errors.0.messages.0', 'This warehouse already has stock movements. Use a cycle count or an adjustment instead.');
});

it('refuses a virtual location as an opening balance bin', function () {
    $this->actingAs($this->importer)->post('/api/imports/opening_balances', [
        'file' => openingSheet([[$this->warehouse->code, 'SUPPLIER', $this->sku->code, 1, '', '', '']]),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.errors.0.messages.0', 'No bin in this warehouse has this code.');
});
