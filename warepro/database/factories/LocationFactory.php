<?php

namespace Database\Factories;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'code' => strtoupper(fake()->unique()->bothify('?-##-##')),
            'zone' => strtoupper(fake()->randomLetter()),
            'kind' => LocationKind::Bin,
            'is_active' => true,
        ];
    }
}
