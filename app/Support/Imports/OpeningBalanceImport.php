<?php

namespace App\Support\Imports;

use App\Enums\LocationKind;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Sku;
use App\Models\StockTransaction;
use App\Models\Warehouse;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Starting stock per bin, from the opening blind count. Posted as one opening-balance
 * transaction per warehouse, against the warehouse's Adjustment location. A warehouse that
 * already has stock movements is refused: after go-live, differences go through counts.
 */
class OpeningBalanceImport implements ImportDefinition
{
    /** @var array<string, Warehouse>|null */
    private ?array $warehouses = null;

    /** @var array<int, bool> whether each warehouse already has stock movements, by warehouse id */
    private array $hasMovements = [];

    /** @var array<int, array<string, Location>> each warehouse's locations by lower-case code */
    private array $locations = [];

    /** @var array<string, Sku>|null the file's SKUs by lower-case code */
    private ?array $skus = null;

    public function __construct(private StockPoster $poster) {}

    public function headings(): array
    {
        return ['warehouse_code', 'location_code', 'sku_code', 'quantity', 'lot_no', 'expiry_date', 'unit_cost'];
    }

    public function rules(): array
    {
        return [
            'warehouse_code' => ['required'],
            'location_code' => ['required'],
            'sku_code' => ['required'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'lot_no' => ['nullable', 'max:60'],
            'expiry_date' => ['nullable', 'date'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function check(Validator $validator, array $row, array $rows): void
    {
        $warehouse = $this->warehouses()[(string) ($row['warehouse_code'] ?? '')] ?? null;
        if (! $warehouse) {
            $validator->errors()->add('warehouse_code', 'No warehouse has this code.');

            return;
        }

        if ($this->hasMovements[$warehouse->id] ??= StockTransaction::query()->where('warehouse_id', $warehouse->id)->exists()) {
            $validator->errors()->add('warehouse_code', 'This warehouse already has stock movements. Use a cycle count or an adjustment instead.');
        }

        $location = $this->location($warehouse, (string) ($row['location_code'] ?? ''));
        if (! $location || $location->isVirtual()) {
            $validator->errors()->add('location_code', 'No bin in this warehouse has this code.');
        }

        $sku = $this->sku((string) ($row['sku_code'] ?? ''), $rows);
        if (! $sku) {
            $validator->errors()->add('sku_code', 'No SKU has this code.');
        } elseif ($sku->track_lot && blank($row['lot_no'] ?? null)) {
            $validator->errors()->add('lot_no', 'This SKU is tracked by lot: give the lot number.');
        }
    }

    public function import(array $rows): void
    {
        foreach (collect($rows)->groupBy('warehouse_code') as $code => $warehouseRows) {
            $warehouse = $this->warehouses()[(string) $code];
            $adjustment = $warehouse->locationOfKind(LocationKind::Adjustment);
            $lines = [];

            foreach ($warehouseRows as $row) {
                $sku = $this->sku((string) $row['sku_code'], $rows) ?? throw (new ModelNotFoundException)->setModel(Sku::class);
                $lot = filled($row['lot_no'] ?? null)
                    ? Lot::query()->firstOrCreate(['sku_id' => $sku->id, 'lot_no' => (string) $row['lot_no']], ['expiry_date' => $row['expiry_date'] ?? null])
                    : null;

                $line = new LedgerLine(
                    location: $this->location($warehouse, (string) $row['location_code']) ?? throw (new ModelNotFoundException)->setModel(Location::class),
                    skuId: $sku->id,
                    quantity: Qty::of($row['quantity']),
                    status: StockStatus::Available,
                    lotId: $lot?->id,
                    unitCost: filled($row['unit_cost'] ?? null) ? Qty::of($row['unit_cost']) : null,
                );

                $lines[] = $line;
                $lines[] = $line->opposite($adjustment);
            }

            $this->poster->post(StockTransactionType::OpeningBalance, $warehouse, $lines, (string) Str::uuid(), note: 'Opening balances imported from Excel');
        }
    }

    /**
     * A warehouse's location by code. The warehouse's locations are read once, not once per row.
     */
    private function location(Warehouse $warehouse, string $code): ?Location
    {
        $this->locations[$warehouse->id] ??= Location::query()
            ->where('warehouse_id', $warehouse->id)
            ->get()
            ->keyBy(fn (Location $location) => mb_strtolower($location->code))
            ->all();

        return $this->locations[$warehouse->id][mb_strtolower($code)] ?? null;
    }

    /**
     * A SKU by code. Every SKU the file names is read in a few queries, not one per row.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function sku(string $code, array $rows): ?Sku
    {
        if ($this->skus === null) {
            $this->skus = [];
            foreach (array_chunk(array_values(array_unique(array_map(fn (array $row) => (string) ($row['sku_code'] ?? ''), $rows))), 1000) as $codes) {
                foreach (Sku::query()->whereIn('code', $codes)->get() as $sku) {
                    $this->skus[mb_strtolower($sku->code)] = $sku;
                }
            }
        }

        return $this->skus[mb_strtolower($code)] ?? null;
    }

    /**
     * @return array<string, Warehouse>
     */
    private function warehouses(): array
    {
        return $this->warehouses ??= Warehouse::query()->get()->keyBy('code')->all();
    }
}
