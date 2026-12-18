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

        if (StockTransaction::query()->where('warehouse_id', $warehouse->id)->exists()) {
            $validator->errors()->add('warehouse_code', 'This warehouse already has stock movements. Use a cycle count or an adjustment instead.');
        }

        $location = $warehouse->locations()->where('code', (string) ($row['location_code'] ?? ''))->first();
        if (! $location || $location->isVirtual()) {
            $validator->errors()->add('location_code', 'No bin in this warehouse has this code.');
        }

        $sku = Sku::query()->where('code', (string) ($row['sku_code'] ?? ''))->first();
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
                $sku = Sku::query()->where('code', (string) $row['sku_code'])->firstOrFail();
                $lot = filled($row['lot_no'] ?? null)
                    ? Lot::query()->firstOrCreate(['sku_id' => $sku->id, 'lot_no' => (string) $row['lot_no']], ['expiry_date' => $row['expiry_date'] ?? null])
                    : null;

                $line = new LedgerLine(
                    location: Location::query()->where('warehouse_id', $warehouse->id)->where('code', (string) $row['location_code'])->firstOrFail(),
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
     * @return array<string, Warehouse>
     */
    private function warehouses(): array
    {
        return $this->warehouses ??= Warehouse::query()->get()->keyBy('code')->all();
    }
}
