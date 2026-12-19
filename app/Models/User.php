<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Permission as PermissionKey;
use App\Models\Concerns\Auditable;
use App\Support\Tenancy\CurrentCustomer;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * Columns left out of the audit log; sign-ins are recorded as their own events.
     *
     * @var list<string>
     */
    protected array $auditExclude = ['last_login_at'];

    /**
     * Permission keys held through the user's roles, loaded once per request.
     *
     * @var list<string>|null
     */
    protected ?array $permissionKeys = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * The customer this user works for.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Whether any of the user's roles grants the permission.
     */
    public function hasPermission(PermissionKey|string $permission): bool
    {
        $key = $permission instanceof PermissionKey ? $permission->value : $permission;

        return in_array($key, $this->permissionKeys(), true);
    }

    /**
     * Read within the user's own customer, so only that customer's roles can ever count.
     *
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        return $this->permissionKeys ??= app(CurrentCustomer::class)->runAs($this->customer_id, fn () => Permission::query()
            ->whereHas('roles.users', fn ($query) => $query->whereKey($this->getKey()))
            ->orderBy('key')
            ->pluck('key')
            ->all());
    }

    /**
     * Replace the user's roles and record the change in the audit log.
     *
     * @param  list<int>  $roleIds
     */
    public function syncRoles(array $roleIds): void
    {
        $before = $this->roles()->orderBy('code')->pluck('code')->all();

        $this->roles()->sync($roleIds);
        $this->permissionKeys = null;

        $after = $this->roles()->orderBy('code')->pluck('code')->all();

        if ($before !== $after) {
            $this->writeAudit('roles_changed', ['roles' => $before], ['roles' => $after]);
        }
    }
}
