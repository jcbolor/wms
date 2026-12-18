<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\ApprovalRuleStep;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    /**
     * List roles. People who manage users or approval rules also see them, to assign them.
     */
    public function index(): AnonymousResourceCollection
    {
        abort_unless(
            Gate::any([Permission::RolesView->value, Permission::UsersManage->value, Permission::ApprovalRulesManage->value]),
            Response::HTTP_FORBIDDEN,
        );

        return RoleResource::collection(
            Role::query()->with('permissions:id')->withCount('users')->orderBy('name')->get(),
        );
    }

    public function store(SaveRoleRequest $request): JsonResponse
    {
        $role = DB::transaction(function () use ($request): Role {
            $role = Role::create([
                ...$request->safe()->only(['name', 'description']),
                'code' => $this->uniqueCode($request->validated('name')),
            ]);

            $role->syncPermissions($request->validated('permission_ids', []));

            return $role;
        });

        return (new RoleResource($role->load('permissions:id')->loadCount('users')))->response()->setStatusCode(201);
    }

    public function update(SaveRoleRequest $request, Role $role): RoleResource
    {
        DB::transaction(function () use ($request, $role): void {
            $role->update($request->safe()->only(['name', 'description']));
            $role->syncPermissions($request->validated('permission_ids', []));
        });

        return new RoleResource($role->load('permissions:id')->loadCount('users'));
    }

    /**
     * Delete a role that nobody holds and no approval step uses.
     *
     * @throws ValidationException
     */
    public function destroy(Role $role): Response
    {
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Remove this role from its users before deleting it.']);
        }

        $usedInApprovals = ApprovalRuleStep::query()
            ->where(fn ($query) => $query->where('role_id', $role->id)->orWhere('escalate_to_role_id', $role->id))
            ->exists();

        if ($usedInApprovals) {
            throw ValidationException::withMessages(['role' => 'This role approves steps in an approval rule. Change those rules first.']);
        }

        $role->delete();

        return response()->noContent();
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 40, '') ?: 'role';
        $code = $base;

        for ($suffix = 2; Role::query()->where('code', $code)->exists(); $suffix++) {
            $code = "{$base}_{$suffix}";
        }

        return $code;
    }
}
