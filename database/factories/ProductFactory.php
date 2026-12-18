<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'name' => ucfirst(fake()->words(2, true)),
            'brand' => fake()->company(),
            'category' => fake()->word(),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}
