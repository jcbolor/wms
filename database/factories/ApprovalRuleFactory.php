<?php

namespace Database\Factories;

use App\Enums\ApprovalAction;
use App\Models\ApprovalRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApprovalRule>
 */
class ApprovalRuleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $action = fake()->randomElement(ApprovalAction::cases());

        return [
            'action' => $action,
            'name' => $action->label().' approval',
            'is_active' => true,
            'auto_approve_max_quantity' => null,
            'auto_approve_max_value' => null,
        ];
    }

    /**
     * Indicate that the rule is switched off.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
