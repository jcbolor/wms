<?php

namespace Database\Factories;

use App\Models\AdjustmentReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdjustmentReason>
 */
class AdjustmentReasonFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('??????')),
            'name' => ucfirst(fake()->words(2, true)),
            'is_active' => true,
        ];
    }
}
