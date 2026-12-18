<?php

namespace App\Http\Resources;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Location
 */
class LocationResource extends JsonResource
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
            'warehouse_id' => $this->warehouse_id,
            'code' => $this->code,
            'zone' => $this->zone,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'is_virtual' => $this->isVirtual(),
            'is_active' => $this->is_active,
        ];
    }
}
