<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveApprovalRuleRequest;
use App\Http\Resources\ApprovalRuleResource;
use App\Models\ApprovalRule;
use App\Support\Approvals\SaveApprovalRule;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ApprovalRuleController extends Controller
{
    /**
     * List the customer's rules, plus every action a rule can be set up for.
     */
    public function index(): AnonymousResourceCollection
    {
        $rules = ApprovalRule::query()->with(['steps.role', 'steps.escalateToRole'])->orderBy('action')->get();

        return ApprovalRuleResource::collection($rules)->additional([
            'meta' => [
                'actions' => collect(ApprovalAction::cases())
                    ->map(fn (ApprovalAction $action) => ['value' => $action->value, 'label' => $action->label()])
                    ->values(),
            ],
        ]);
    }

    public function store(SaveApprovalRuleRequest $request, SaveApprovalRule $saveApprovalRule): JsonResponse
    {
        $rule = $saveApprovalRule->handle(new ApprovalRule, $request->validated());

        return (new ApprovalRuleResource($rule))->response()->setStatusCode(201);
    }

    /**
     * Give every action that has no rule yet a simple one: one approver role, no automatic
     * approval. Actions that already have a rule, on or off, are left as they are.
     */
    public function starter(Request $request, SaveApprovalRule $saveApprovalRule, CurrentCustomer $currentCustomer): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('customer_id', $currentCustomer->id())],
        ], [
            'role_id.required' => 'Choose who approves.',
        ]);

        $existing = ApprovalRule::query()->pluck('action')->map(fn (ApprovalAction $action) => $action->value)->all();

        $created = DB::transaction(fn () => collect(ApprovalAction::cases())
            ->reject(fn (ApprovalAction $action) => in_array($action->value, $existing, true))
            ->map(fn (ApprovalAction $action) => $saveApprovalRule->handle(new ApprovalRule, [
                'action' => $action->value,
                'name' => $action->label().' approval',
                'is_active' => true,
                'steps' => [['role_id' => $validated['role_id']]],
            ]))
            ->values());

        return ApprovalRuleResource::collection($created);
    }

    public function update(SaveApprovalRuleRequest $request, ApprovalRule $approvalRule, SaveApprovalRule $saveApprovalRule): ApprovalRuleResource
    {
        return new ApprovalRuleResource($saveApprovalRule->handle($approvalRule, $request->validated()));
    }

    public function destroy(ApprovalRule $approvalRule): Response
    {
        $approvalRule->delete();

        return response()->noContent();
    }
}
