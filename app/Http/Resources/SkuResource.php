<?php

namespace App\Http\Resources;

use App\Models\Sku;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sku
 */
class SkuResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'code' => $this->code,
            'color' => $this->color,
            'size' => $this->size,
            'description' => $this->whenLoaded('product', fn () => $this->description()),
            'base_uom_id' => $this->base_uom_id,
            'base_unit' => $this->whenLoaded('baseUnit', fn () => $this->baseUnit->code),
            'track_lot' => $this->track_lot,
            'track_expiry' => $this->track_expiry,
            'min_quantity' => $this->min_quantity,
            'is_active' => $this->is_active,
            'units' => $this->whenLoaded('units', fn () => $this->units->map(fn ($unit) => [
                'id' => $unit->id,
                'uom_id' => $unit->uom_id,
                'unit' => $unit->relationLoaded('unit') ? $unit->unit->code : null,
                'factor' => $unit->factor,
                'barcode' => $unit->barcode,
            ])->values()),
        ];
    }
}
