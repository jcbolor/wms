<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Support\Approvals\ApprovalWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalWorkflow $workflow) {}

    /**
     * Requests waiting for the signed-in user's decision, oldest first.
     */
    public function inbox(Request $request): AnonymousResourceCollection
    {
        return ApprovalRequestResource::collection($this->workflow->inboxFor($request->user())->load('requester'));
    }

    /**
     * How many requests wait for the signed-in user, for the sidebar badge.
     */
    public function count(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $this->workflow->inboxFor($request->user())->count()]]);
    }

    /**
     * Every approval request, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ApprovalStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return ApprovalRequestResource::collection(
            ApprovalRequest::query()
                ->with(['requester', 'decisions.user'])
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    public function decide(Request $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'comment' => ['nullable', 'string', 'max:255', 'required_if:approve,false'],
        ], ['comment.required_if' => 'Say why you are rejecting it.']);

        return new ApprovalRequestResource($this->workflow->decide($approvalRequest, $request->user(), $data['approve'], $data['comment'] ?? null));
    }
}
