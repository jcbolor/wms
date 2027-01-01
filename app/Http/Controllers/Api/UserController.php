<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Search\WordSearch;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(private CurrentCustomer $currentCustomer) {}

    /**
     * List the customer's users, with search, filters, sorting and paging.
     */
    public function index(Request $request, WordSearch $wordSearch): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort_by' => ['nullable', Rule::in(['name', 'email', 'last_login_at', 'created_at'])],
            'sort_desc' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $users = User::query()
            ->where('customer_id', $this->currentCustomer->id())
            ->with('roles:id,code,name')
            ->when($filters['search'] ?? null, function ($query, string $search) use ($wordSearch) {
                // One lookup per field, so each can use its index.
                $term = $wordSearch->startingWith($search);
                $people = fn () => User::query()->select('id')->where('customer_id', $this->currentCustomer->id());
                $query->whereIn('id', $people()->whereLike('name', $term)
                    ->union($people()->whereLike('email', $term))
                    ->union($wordSearch->whereWordsStart($people(), ['name'], $wordSearch->words($search))));
            })
            ->when($filters['role_id'] ?? null, fn ($query, int $roleId) => $query->whereHas('roles', fn ($query) => $query->whereKey($roleId)))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderBy($filters['sort_by'] ?? 'name', $request->boolean('sort_desc') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return UserResource::collection($users);
    }

    /**
     * Add a user to the current customer.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = new User($request->safe()->only(['name', 'email', 'password', 'is_active']));
            $user->customer_id = $this->currentCustomer->id();
            $user->save();

            $user->syncRoles($request->validated('role_ids', []));

            return $user;
        });

        return (new UserResource($user->load('roles')))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load('roles'));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        DB::transaction(function () use ($request, $user): void {
            $attributes = $request->safe()->only(['name', 'email', 'is_active']);

            if ($request->filled('password')) {
                $attributes['password'] = $request->validated('password');
            }

            $user->update($attributes);

            if ($request->has('role_ids')) {
                $user->syncRoles($request->validated('role_ids', []));
            }
        });

        return new UserResource($user->load('roles'));
    }
}
