<?php

namespace App\Support\Approvals;

use App\Models\ApprovalRule;
use Illuminate\Support\Facades\DB;

/**
 * Creates or changes an approval rule and its steps as one unit.
 *
 * Any change bumps the rule's version, and the steps (first set or changed) are written to the audit log.
 */
class SaveApprovalRule
{
    /**
     * @param  array{action?: string, name: string, is_active?: bool, auto_approve_max_quantity?: numeric-string|null, auto_approve_max_value?: numeric-string|null, steps: list<array{role_id: int, sla_minutes?: int|null, escalate_to_role_id?: int|null}>}  $data
     */
    public function handle(ApprovalRule $rule, array $data): ApprovalRule
    {
        return DB::transaction(function () use ($rule, $data): ApprovalRule {
            $stepsBefore = $rule->exists ? $this->stepSummary($rule) : [];

            $rule->fill(collect($data)->except('steps')->all());

            $stepsAfter = collect($data['steps'])->values()->map(fn (array $step, int $index) => [
                'sequence' => $index + 1,
                'role_id' => (int) $step['role_id'],
                'sla_minutes' => isset($step['sla_minutes']) ? (int) $step['sla_minutes'] : null,
                'escalate_to_role_id' => isset($step['escalate_to_role_id']) ? (int) $step['escalate_to_role_id'] : null,
            ])->all();

            $stepsChanged = $stepsBefore !== $stepsAfter;

            if ($rule->exists && ($rule->isDirty() || $stepsChanged)) {
                $rule->version++;
            }

            $rule->save();

            if ($stepsChanged) {
                $rule->steps()->delete();
                $rule->steps()->createMany($stepsAfter);

                $rule->writeAudit('steps_changed', ['steps' => $stepsBefore], ['steps' => $stepsAfter]);
            }

            return $rule->load(['steps.role', 'steps.escalateToRole']);
        });
    }

    /**
     * @return list<array{sequence: int, role_id: int, sla_minutes: int|null, escalate_to_role_id: int|null}>
     */
    private function stepSummary(ApprovalRule $rule): array
    {
        return $rule->steps()->get()->map(fn ($step) => [
            'sequence' => $step->sequence,
            'role_id' => $step->role_id,
            'sla_minutes' => $step->sla_minutes,
            'escalate_to_role_id' => $step->escalate_to_role_id,
        ])->all();
    }
}
