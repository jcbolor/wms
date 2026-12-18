import {
    mdiAccountGroupOutline,
    mdiCheckDecagramOutline,
    mdiHistory,
    mdiShieldAccountOutline,
    mdiViewDashboardOutline,
} from '@mdi/js';

/** Sidebar sections; an item shows only when the user holds its permission. */
export const navigation = [
    {
        title: 'Overview',
        items: [{ title: 'Dashboard', icon: mdiViewDashboardOutline, to: { name: 'dashboard' } }],
    },
    {
        title: 'Administration',
        items: [
            { title: 'Users', icon: mdiAccountGroupOutline, to: { name: 'users' }, permission: 'users.view', description: 'Add people and choose what they can do.' },
            { title: 'Roles & permissions', icon: mdiShieldAccountOutline, to: { name: 'roles' }, permission: 'roles.view', description: 'Group permissions into roles like Team Leader.' },
            { title: 'Approval rules', icon: mdiCheckDecagramOutline, to: { name: 'approval-rules' }, permission: 'approval_rules.view', description: 'Who approves each warehouse action, and when.' },
            { title: 'Audit log', icon: mdiHistory, to: { name: 'audit-log' }, permission: 'audit_log.view', description: 'Every change and sign-in, kept permanently.' },
        ],
    },
];
