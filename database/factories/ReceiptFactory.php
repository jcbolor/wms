<?php

namespace Database\Factories;

use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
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
            'receipt_no' => 'RCV-'.fake()->unique()->numerify('######'),
            'reference' => fake()->bothify('PO-#####'),
            'supplier_name' => fake()->company(),
            'status' => ReceiptStatus::Draft,
        ];
    }
}
