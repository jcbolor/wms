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

    /**
     * The heading the permission is listed under when editing a role.
     */
    public function group(): string
    {
        return match ($this) {
            self::UsersView, self::UsersManage => 'Users',
            self::RolesView, self::RolesManage => 'Roles',
            self::ApprovalRulesView, self::ApprovalRulesManage => 'Approval rules',
            self::AuditLogView => 'Audit log',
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
        };
    }
}
