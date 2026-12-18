<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionKey;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Seeder;

/**
 * Starting roles for a new customer, taken from the WarePro baseline.
 * They are ordinary rows afterwards: admins rename them, change their permissions or add more.
 */
class DefaultRolesSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, description: string, permissions: list<PermissionKey>}>
     */
    private const ROLES = [
        'administrator' => [
            'name' => 'Administrator',
            'description' => 'Manages users, roles and approval rules.',
            'permissions' => [
                PermissionKey::UsersView, PermissionKey::UsersManage,
                PermissionKey::RolesView, PermissionKey::RolesManage,
                PermissionKey::ApprovalRulesView, PermissionKey::ApprovalRulesManage,
                PermissionKey::AuditLogView,
            ],
        ],
        'warehouse_manager' => [
            'name' => 'Warehouse Manager',
            'description' => 'Final approver for warehouse actions and discrepancies.',
            'permissions' => [
                PermissionKey::UsersView, PermissionKey::RolesView,
                PermissionKey::ApprovalRulesView, PermissionKey::AuditLogView,
            ],
        ],
        'team_leader' => [
            'name' => 'Team Leader',
            'description' => 'Reviews staff requests before Warehouse Manager approval.',
            'permissions' => [],
        ],
        'warehouse_staff' => [
            'name' => 'Warehouse Staff',
            'description' => 'Receives, moves, picks and counts stock.',
            'permissions' => [],
        ],
        'requestor' => [
            'name' => 'Requestor',
            'description' => 'Raises stock requests and views their status.',
            'permissions' => [],
        ],
    ];

    /**
     * Seed the default roles for every customer that has none.
     */
    public function run(): void
    {
        Customer::query()->each(fn (Customer $customer) => $this->forCustomer($customer));
    }

    public function forCustomer(Customer $customer): void
    {
        app(CurrentCustomer::class)->runAs($customer->id, function (): void {
            if (Role::query()->exists()) {
                return;
            }

            $permissionIds = Permission::query()->pluck('id', 'key');

            foreach (self::ROLES as $code => $definition) {
                $role = Role::create([
                    'code' => $code,
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                ]);

                $role->syncPermissions(
                    collect($definition['permissions'])->map(fn (PermissionKey $key) => $permissionIds[$key->value])->all(),
                );
            }
        });
    }
}
