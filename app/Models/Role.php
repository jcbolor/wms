<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['code', 'name', 'description'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use Auditable, BelongsToCustomer, HasFactory;

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Replace the role's permissions and record the change in the audit log.
     *
     * @param  list<int>  $permissionIds
     */
    public function syncPermissions(array $permissionIds): void
    {
        $before = $this->permissions()->orderBy('key')->pluck('key')->all();

        $this->permissions()->sync($permissionIds);

        $after = $this->permissions()->orderBy('key')->pluck('key')->all();

        if ($before !== $after) {
            $this->writeAudit('permissions_changed', ['permissions' => $before], ['permissions' => $after]);
        }
    }
}
