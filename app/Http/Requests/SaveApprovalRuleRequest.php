<?php

namespace App\Http\Requests;

use App\Enums\ApprovalAction;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveApprovalRuleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The action is set when the rule is created and cannot be changed afterwards.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $customerId = app(CurrentCustomer::class)->id();
        $customerRole = Rule::exists('roles', 'id')->where('customer_id', $customerId);
        $creating = $this->route('approval_rule') === null;

        return [
            'action' => $creating
                ? ['required', Rule::enum(ApprovalAction::class), Rule::unique('approval_rules', 'action')->where('customer_id', $customerId)]
                : ['prohibited'],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['boolean'],
            'auto_approve_max_quantity' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999999999'],
            'auto_approve_max_value' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999999'],
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.role_id' => ['required', 'integer', $customerRole],
            'steps.*.sla_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
            'steps.*.escalate_to_role_id' => ['nullable', 'integer', $customerRole, 'different:steps.*.role_id'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.unique' => 'This action already has an approval rule.',
            'action.prohibited' => 'The action of an existing rule cannot be changed.',
            'steps.required' => 'Add at least one approval step.',
            'steps.*.role_id.required' => 'Choose who approves this step.',
            'steps.*.escalate_to_role_id.different' => 'Escalate to a different role than the one approving the step.',
        ];
    }
}
