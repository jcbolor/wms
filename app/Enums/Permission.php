<?php

namespace App\Enums;

/**
 * Every permission the code checks. A permission exists because code enforces it,
 * so the list lives here; `warepro:sync-permissions` writes it to the permissions table,
 * where admins grant it to roles.
 */
enum Permission: string
{
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';
    case ApprovalRulesView = 'approval_rules.view';
    case ApprovalRulesManage = 'approval_rules.manage';
    case AuditLogView = 'audit_log.view';
    case SettingsManage = 'settings.manage';

    case MasterDataView = 'master_data.view';
    case MasterDataManage = 'master_data.manage';
    case ImportsRun = 'imports.run';

    case StockView = 'stock.view';
    case CostsView = 'costs.view';

    case ReceivingPerform = 'receiving.perform';
    case ReceivingCheck = 'receiving.check';
    case PutawayPerform = 'putaway.perform';

    case TransfersRequest = 'transfers.request';
    case TransfersPerform = 'transfers.perform';
    case AdjustmentsRequest = 'adjustments.request';
    case CountsManage = 'counts.manage';
    case CountsPerform = 'counts.perform';

    case StockRequestsCreate = 'stock_requests.create';
    case StockRequestsView = 'stock_requests.view';
    case PickingPerform = 'picking.perform';
    case PackingPerform = 'packing.perform';
    case PackingVerify = 'packing.verify';
    case DispatchPerform = 'dispatch.perform';
    case DeliveriesConfirm = 'deliveries.confirm';

    case ReturnsReceive = 'returns.receive';

    case ApprovalsView = 'approvals.view';
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';

    case AlertsStock = 'alerts.stock';
    case AlertsMovements = 'alerts.movements';

    /**
     * The heading the permission is listed under when editing a role.
     */
    public function group(): string
    {
        return match ($this) {
            self::UsersView, self::UsersManage, self::RolesView, self::RolesManage,
            self::ApprovalRulesView, self::ApprovalRulesManage, self::AuditLogView, self::SettingsManage => 'Administration',
            self::MasterDataView, self::MasterDataManage, self::ImportsRun => 'Master data',
            self::StockView, self::CostsView, self::ReportsView, self::ReportsExport => 'Stock and reports',
            self::ReceivingPerform, self::ReceivingCheck, self::PutawayPerform => 'Inbound',
            self::TransfersRequest, self::TransfersPerform, self::AdjustmentsRequest, self::CountsManage, self::CountsPerform => 'Inventory control',
            self::StockRequestsCreate, self::StockRequestsView, self::PickingPerform, self::PackingPerform,
            self::PackingVerify, self::DispatchPerform, self::DeliveriesConfirm => 'Outbound',
            self::ReturnsReceive => 'Returns',
            self::ApprovalsView => 'Approvals',
            self::AlertsStock, self::AlertsMovements => 'Alerts',
        };
    }

    /**
     * The initial label, written once when the permission is first synced.
     */
    public function label(): string
    {
        return match ($this) {
            self::UsersView => 'View users',
            self::UsersManage => 'Add and edit users',
            self::RolesView => 'View roles',
            self::RolesManage => 'Add and edit roles and their permissions',
            self::ApprovalRulesView => 'View approval rules',
            self::ApprovalRulesManage => 'Change approval rules',
            self::AuditLogView => 'View the audit log',
            self::SettingsManage => 'Change warehouse settings, units, stores and reasons',
            self::MasterDataView => 'View products, SKUs, warehouses and bins',
            self::MasterDataManage => 'Add and edit products, SKUs, warehouses and bins',
            self::ImportsRun => 'Import data from Excel',
            self::StockView => 'View stock on hand and movements',
            self::CostsView => 'See costs and stock value',
            self::ReceivingPerform => 'Receive deliveries',
            self::ReceivingCheck => 'Recount deliveries as the independent checker',
            self::PutawayPerform => 'Put received stock away',
            self::TransfersRequest => 'Request bin transfers',
            self::TransfersPerform => 'Carry out approved transfers',
            self::AdjustmentsRequest => 'Request inventory adjustments and status changes',
            self::CountsManage => 'Plan cycle counts',
            self::CountsPerform => 'Count stock',
            self::StockRequestsCreate => 'Raise stock requests',
            self::StockRequestsView => 'View stock requests',
            self::PickingPerform => 'Pick stock',
            self::PackingPerform => 'Pack orders',
            self::PackingVerify => 'Verify packed contents as the independent checker',
            self::DispatchPerform => 'Release dispatches',
            self::DeliveriesConfirm => 'Confirm deliveries at the store',
            self::ReturnsReceive => 'Receive returns',
            self::ApprovalsView => 'See the approvals inbox',
            self::ReportsView => 'View reports',
            self::ReportsExport => 'Export reports to Excel',
            self::AlertsStock => 'Get stock alerts: corrections, low stock and the daily summary',
            self::AlertsMovements => 'Get an alert for every stock movement',
        };
    }
}
