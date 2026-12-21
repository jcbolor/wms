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
     * @var array<string, array{name: string, description: string, permissions: list<PermissionKey>|'all'}>
     */
    private const ROLES = [
        'administrator' => [
            'name' => 'Administrator',
            'description' => 'Manages users, roles, approval rules, settings and master data.',
            'permissions' => 'all',
        ],
        'warehouse_manager' => [
            'name' => 'Warehouse Manager',
            'description' => 'Final approver for warehouse actions and discrepancies.',
            'permissions' => [
                PermissionKey::UsersView, PermissionKey::RolesView, PermissionKey::ApprovalRulesView, PermissionKey::AuditLogView,
                PermissionKey::MasterDataView, PermissionKey::MasterDataManage, PermissionKey::ImportsRun,
                PermissionKey::StockView, PermissionKey::CostsView, PermissionKey::ReportsView, PermissionKey::ReportsExport,
                PermissionKey::TransfersRequest, PermissionKey::AdjustmentsRequest, PermissionKey::CountsManage,
                PermissionKey::StockRequestsView, PermissionKey::ApprovalsView,
                PermissionKey::AlertsStock, PermissionKey::AlertsMovements,
            ],
        ],
        'team_leader' => [
            'name' => 'Team Leader',
            'description' => 'Reviews staff requests and checks receipts and packing.',
            'permissions' => [
                PermissionKey::MasterDataView, PermissionKey::StockView, PermissionKey::ReportsView,
                PermissionKey::ReceivingCheck, PermissionKey::PackingVerify, PermissionKey::TransfersRequest,
                PermissionKey::AdjustmentsRequest, PermissionKey::CountsPerform, PermissionKey::StockRequestsView,
                PermissionKey::ApprovalsView,
            ],
        ],
        'warehouse_staff' => [
            'name' => 'Warehouse Staff',
            'description' => 'Receives, moves, picks, packs and counts stock.',
            'permissions' => [
                PermissionKey::MasterDataView, PermissionKey::StockView, PermissionKey::ReceivingPerform,
                PermissionKey::PutawayPerform, PermissionKey::TransfersRequest, PermissionKey::TransfersPerform,
                PermissionKey::CountsPerform, PermissionKey::StockRequestsView, PermissionKey::PickingPerform,
                PermissionKey::PackingPerform, PermissionKey::DispatchPerform, PermissionKey::ReturnsReceive,
            ],
        ],
        'requestor' => [
            'name' => 'Requestor',
            'description' => 'Raises stock requests for a store and confirms deliveries.',
            'permissions' => [
                PermissionKey::StockRequestsCreate, PermissionKey::StockRequestsView, PermissionKey::DeliveriesConfirm,
            ],
        ],
    ];

    /**
     * Seed the default roles for every customer.
     */
    public function run(): void
    {
        Customer::query()->each(fn (Customer $customer) => $this->forCustomer($customer));
    }

    /**
     * Create any missing default roles and grant them their default permissions.
     *
     * Re-running adds missing roles and re-grants each role's default permissions,
     * including any an admin removed; it never removes a permission.
     */
    public function forCustomer(Customer $customer): void
    {
        app(CurrentCustomer::class)->runAs($customer->id, function (): void {
            $permissionIds = Permission::query()->pluck('id', 'key');

            foreach (self::ROLES as $code => $definition) {
                $role = Role::query()->firstOrCreate(
                    ['code' => $code],
                    ['name' => $definition['name'], 'description' => $definition['description']],
                );

                $granted = $definition['permissions'] === 'all'
                    ? $permissionIds->values()->all()
                    : collect($definition['permissions'])->map(fn (PermissionKey $key) => $permissionIds[$key->value])->all();

                $role->syncPermissions(array_values(array_unique([
                    ...$role->permissions()->pluck('permissions.id')->all(),
                    ...$granted,
                ])));
            }
        });
    }
}
