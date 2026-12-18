<?php

namespace Database\Factories;

use App\Models\ApprovalRule;
use App\Models\ApprovalRuleStep;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApprovalRuleStep>
 */
class ApprovalRuleStepFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approval_rule_id' => ApprovalRule::factory(),
            'sequence' => 1,
            'role_id' => Role::factory(),
            'sla_minutes' => null,
            'escalate_to_role_id' => null,
        ];
    }
}
