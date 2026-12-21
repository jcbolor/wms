import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useNotifyStore } from '../stores/notify';

// Pages are loaded on demand, so the first load on a handheld stays small.
const routes = [
    {
        path: '/login',
        name: 'login',
        component: () => import('../pages/LoginPage.vue'),
        meta: { guest: true },
    },
    {
        path: '/forgot-password',
        name: 'forgot-password',
        component: () => import('../pages/ForgotPasswordPage.vue'),
        meta: { guest: true },
    },
    {
        path: '/reset-password/:token',
        name: 'reset-password',
        component: () => import('../pages/ResetPasswordPage.vue'),
        meta: { guest: true },
    },
    {
        path: '/',
        component: () => import('../layouts/AppLayout.vue'),
        meta: { auth: true },
        children: [
            { path: '', redirect: { name: 'dashboard' } },
            {
                path: 'dashboard',
                name: 'dashboard',
                component: () => import('../pages/DashboardPage.vue'),
                meta: { title: 'Dashboard' },
            },
            {
                path: 'notifications',
                name: 'notifications',
                component: () => import('../pages/NotificationsPage.vue'),
                meta: { title: 'Notifications' },
            },
            {
                path: 'inbound/receipts',
                name: 'receipts',
                component: () => import('../pages/inbound/ReceiptsPage.vue'),
                meta: { title: 'Receiving', section: 'Inbound', permission: ['receiving.perform', 'receiving.check', 'stock.view'] },
            },
            {
                path: 'inbound/receipts/:id',
                name: 'receipt',
                component: () => import('../pages/inbound/ReceiptDetailPage.vue'),
                meta: { title: 'Receipt', section: 'Inbound', permission: ['receiving.perform', 'receiving.check', 'stock.view'] },
            },
            {
                path: 'inbound/putaway',
                name: 'putaway',
                component: () => import('../pages/inbound/PutawayPage.vue'),
                meta: { title: 'Put-away', section: 'Inbound', permission: 'putaway.perform' },
            },
            {
                path: 'inventory/transfers',
                name: 'transfers',
                component: () => import('../pages/inventory/TransfersPage.vue'),
                meta: { title: 'Bin transfers', section: 'Inventory', permission: ['transfers.request', 'transfers.perform', 'stock.view'] },
            },
            {
                path: 'inventory/adjustments',
                name: 'adjustments',
                component: () => import('../pages/inventory/AdjustmentsPage.vue'),
                meta: { title: 'Adjustments', section: 'Inventory', permission: ['adjustments.request', 'stock.view'] },
            },
            {
                path: 'inventory/counts',
                name: 'cycle-counts',
                component: () => import('../pages/inventory/CycleCountsPage.vue'),
                meta: { title: 'Cycle counts', section: 'Inventory', permission: ['counts.manage', 'counts.perform', 'stock.view'] },
            },
            {
                path: 'inventory/counts/:id',
                name: 'cycle-count',
                component: () => import('../pages/inventory/CycleCountDetailPage.vue'),
                meta: { title: 'Cycle count', section: 'Inventory', permission: ['counts.manage', 'counts.perform', 'stock.view'] },
            },
            {
                path: 'outbound/requests',
                name: 'stock-requests',
                component: () => import('../pages/outbound/StockRequestsPage.vue'),
                meta: { title: 'Stock requests', section: 'Outbound', permission: ['stock_requests.view', 'stock_requests.create', 'picking.perform', 'packing.perform', 'packing.verify', 'dispatch.perform'] },
            },
            {
                path: 'outbound/requests/:id',
                name: 'stock-request',
                component: () => import('../pages/outbound/StockRequestDetailPage.vue'),
                meta: { title: 'Stock request', section: 'Outbound', permission: ['stock_requests.view', 'stock_requests.create', 'picking.perform', 'packing.perform', 'packing.verify', 'dispatch.perform'] },
            },
            {
                path: 'returns',
                name: 'returns',
                component: () => import('../pages/returns/ReturnsPage.vue'),
                meta: { title: 'Returns', section: 'Outbound', permission: ['returns.receive', 'stock.view', 'approvals.view'] },
            },
            {
                path: 'approvals',
                name: 'approvals',
                component: () => import('../pages/approvals/ApprovalsPage.vue'),
                meta: { title: 'Approvals', section: 'Overview' },
            },
            {
                path: 'reports',
                name: 'reports',
                component: () => import('../pages/reports/ReportsPage.vue'),
                meta: { title: 'Reports', section: 'Overview', permission: ['reports.view', 'stock.view'] },
            },
            {
                path: 'master/products',
                name: 'products',
                component: () => import('../pages/master/ProductsPage.vue'),
                meta: { title: 'Products & SKUs', section: 'Master data', permission: 'master_data.view' },
            },
            {
                path: 'master/locations',
                name: 'locations',
                component: () => import('../pages/master/LocationsPage.vue'),
                meta: { title: 'Warehouses & bins', section: 'Master data', permission: 'master_data.view' },
            },
            {
                path: 'master/import',
                name: 'import',
                component: () => import('../pages/master/ImportPage.vue'),
                meta: { title: 'Import from Excel', section: 'Master data', permission: 'imports.run' },
            },
            {
                path: 'admin/settings',
                name: 'settings',
                component: () => import('../pages/settings/SettingsPage.vue'),
                meta: { title: 'Settings', section: 'Administration', permission: 'settings.manage' },
            },
            {
                path: 'admin/users',
                name: 'users',
                component: () => import('../pages/admin/UsersPage.vue'),
                meta: { title: 'Users', section: 'Administration', permission: 'users.view' },
            },
            {
                path: 'admin/roles',
                name: 'roles',
                component: () => import('../pages/admin/RolesPage.vue'),
                meta: { title: 'Roles & permissions', section: 'Administration', permission: 'roles.view' },
            },
            {
                path: 'admin/approval-rules',
                name: 'approval-rules',
                component: () => import('../pages/admin/ApprovalRulesPage.vue'),
                meta: { title: 'Approval rules', section: 'Administration', permission: 'approval_rules.view' },
            },
            {
                path: 'admin/audit-log',
                name: 'audit-log',
                component: () => import('../pages/admin/AuditLogPage.vue'),
                meta: { title: 'Audit log', section: 'Administration', permission: 'audit_log.view' },
            },
        ],
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('../pages/NotFoundPage.vue'),
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior: () => ({ top: 0 }),
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();

    if (!auth.checked) {
        await auth.fetchUser();
    }

    if (to.meta.auth && !auth.isSignedIn) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }

    if (to.meta.guest && auth.isSignedIn) {
        return { name: 'dashboard' };
    }

    if (to.meta.permission && !auth.canAny([to.meta.permission].flat())) {
        useNotifyStore().error('You do not have access to that page.');

        return { name: 'dashboard' };
    }
});

export default router;
