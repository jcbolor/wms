<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveApprovalRuleRequest;
use App\Http\Resources\ApprovalRuleResource;
use App\Models\ApprovalRule;
use App\Support\Approvals\SaveApprovalRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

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
