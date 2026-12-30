<?php

namespace App\Support\Imports;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\Warehouse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Bins (and docks or packing areas) for existing warehouses. Rows with an existing code update it.
 */
class LocationImport implements ImportDefinition
{
    /** @var array<string, int>|null */
    private ?array $warehouses = null;

    /** @var array<string, int>|null how often each warehouse and location code appears in the file */
    private ?array $occurrences = null;

    /**
     * Warehouse ids by code, loaded on first use.
     *
     * @return array<string, int>
     */
    private function warehouses(): array
    {
        return $this->warehouses ??= Warehouse::query()->pluck('id', 'code')->all();
    }

    public function headings(): array
    {
        return ['warehouse_code', 'location_code', 'zone', 'kind'];
    }

    public function rules(): array
    {
        return [
            'warehouse_code' => ['required', 'string'],
            'location_code' => ['required', 'string', 'max:40'],
            'zone' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', Rule::in([LocationKind::Bin->value, LocationKind::Dock->value, LocationKind::Staging->value])],
        ];
    }

    public function check(Validator $validator, array $row, array $rows): void
    {
        if (! isset($this->warehouses()[(string) ($row['warehouse_code'] ?? '')])) {
            $validator->errors()->add('warehouse_code', 'No warehouse has this code.');
        }

        // Counted once for the whole file, not once per row.
        $key = fn (array $row): string => ($row['warehouse_code'] ?? '')."\0".strtolower((string) ($row['location_code'] ?? ''));
        $this->occurrences ??= array_count_values(array_map($key, $rows));

        if ($this->occurrences[$key($row)] > 1) {
            $validator->errors()->add('location_code', 'This location appears more than once in the file.');
        }
    }

    public function import(array $rows): void
    {
        foreach ($rows as $row) {
            Location::query()->updateOrCreate(
                ['warehouse_id' => $this->warehouses()[(string) $row['warehouse_code']], 'code' => (string) $row['location_code']],
                ['zone' => $row['zone'] ?? null, 'kind' => $row['kind'] ?? LocationKind::Bin->value],
            );
        }
    }
}
