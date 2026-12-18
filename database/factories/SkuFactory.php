<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sku;
use App\Models\UnitOfMeasure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sku>
 */
class SkuFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'code' => strtoupper(fake()->unique()->bothify('SKU-#####')),
            'color' => fake()->safeColorName(),
            'size' => fake()->randomElement(['S', 'M', 'L']),
            'base_uom_id' => UnitOfMeasure::factory(),
            'track_lot' => false,
            'track_expiry' => false,
            'is_active' => true,
        ];
    }

    /**
     * Give the SKU its base pack level, so it can be scanned and moved.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Sku $sku): void {
            $sku->units()->create(['uom_id' => $sku->base_uom_id, 'factor' => 1, 'barcode' => fake()->unique()->ean13()]);
        });
    }
}
