<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user, with what the app needs to decide which screens to show.
 *
 * @mixin User
 */
class CurrentUserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'customer' => [
                'id' => $this->customer->id,
                'code' => $this->customer->code,
                'name' => $this->customer->name,
            ],
            'roles' => $this->roles->pluck('name')->values(),
            'permissions' => $this->permissionKeys(),
            'settings' => collect(config('warepro.settings'))->keys()->mapWithKeys(fn (string $key) => [$key => $this->customer->setting($key)]),
        ];
    }
}
