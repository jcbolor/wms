import {
    mdiAccountGroupOutline,
    mdiChartBoxOutline,
    mdiInboxArrowDownOutline,
    mdiKeyboardReturn,
    mdiStorefrontOutline,
    mdiClipboardListOutline,
    mdiPlusMinusVariant,
    mdiSwapHorizontal,
    mdiTrayArrowDown,
    mdiTruckDeliveryOutline,
    mdiCogOutline,
    mdiFileImportOutline,
    mdiShapeOutline,
    mdiWarehouse,
    mdiCheckDecagramOutline,
    mdiHistory,
    mdiShieldAccountOutline,
    mdiViewDashboardOutline,
} from '@mdi/js';

/** Sidebar sections; an item shows when the user holds its permission (or any of a list). */
export const navigation = [
    {
        title: 'Overview',
        items: [
            { title: 'Dashboard', icon: mdiViewDashboardOutline, to: { name: 'dashboard' } },
            { title: 'Approvals', icon: mdiInboxArrowDownOutline, to: { name: 'approvals' }, badge: 'inbox' },
            { title: 'Reports', icon: mdiChartBoxOutline, to: { name: 'reports' }, permission: ['reports.view', 'stock.view'] },
        ],
    },
    {
        title: 'Inbound',
        items: [
            { title: 'Receiving', icon: mdiTruckDeliveryOutline, to: { name: 'receipts' }, permission: ['receiving.perform', 'receiving.check', 'stock.view'] },
            { title: 'Put-away', icon: mdiTrayArrowDown, to: { name: 'putaway' }, permission: 'putaway.perform' },
        ],
    },
    {
        title: 'Inventory',
        items: [
            { title: 'Bin transfers', icon: mdiSwapHorizontal, to: { name: 'transfers' }, permission: ['transfers.request', 'transfers.perform', 'stock.view'] },
            { title: 'Adjustments', icon: mdiPlusMinusVariant, to: { name: 'adjustments' }, permission: ['adjustments.request', 'stock.view'] },
            { title: 'Cycle counts', icon: mdiClipboardListOutline, to: { name: 'cycle-counts' }, permission: ['counts.manage', 'counts.perform', 'stock.view'] },
        ],
    },
    {
        title: 'Outbound',
        items: [
            { title: 'Stock requests', icon: mdiStorefrontOutline, to: { name: 'stock-requests' }, permission: ['stock_requests.view', 'stock_requests.create', 'picking.perform', 'packing.perform', 'packing.verify', 'dispatch.perform'] },
            { title: 'Returns', icon: mdiKeyboardReturn, to: { name: 'returns' }, permission: ['returns.receive', 'stock.view', 'approvals.view'] },
        ],
    },
    {
        title: 'Master data',
        items: [
            { title: 'Products & SKUs', icon: mdiShapeOutline, to: { name: 'products' }, permission: 'master_data.view' },
            { title: 'Warehouses & bins', icon: mdiWarehouse, to: { name: 'locations' }, permission: 'master_data.view' },
            { title: 'Import from Excel', icon: mdiFileImportOutline, to: { name: 'import' }, permission: 'imports.run' },
        ],
    },
    {
        title: 'Administration',
        items: [
            { title: 'Users', icon: mdiAccountGroupOutline, to: { name: 'users' }, permission: 'users.view', description: 'Add people and choose what they can do.' },
            { title: 'Roles & permissions', icon: mdiShieldAccountOutline, to: { name: 'roles' }, permission: 'roles.view', description: 'Group permissions into roles like Team Leader.' },
            { title: 'Approval rules', icon: mdiCheckDecagramOutline, to: { name: 'approval-rules' }, permission: 'approval_rules.view', description: 'Who approves each warehouse action, and when.' },
            { title: 'Audit log', icon: mdiHistory, to: { name: 'audit-log' }, permission: 'audit_log.view', description: 'Every change and sign-in, kept permanently.' },
            { title: 'Settings', icon: mdiCogOutline, to: { name: 'settings' }, permission: 'settings.manage' },
        ],
    },
];
