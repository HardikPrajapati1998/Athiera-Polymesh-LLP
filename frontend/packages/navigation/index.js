/**
 * Central sidebar menu configuration.
 *
 * `label` is the existing page key used by the app shell (kept unchanged so every
 * page, breadcrumb and permission check behaves exactly as before); `title` is the
 * text shown in the menu. An item with a `permission` is only visible to users who
 * hold that permission.
 */
export const navigationGroups = [
    {
        key: 'administration',
        title: 'Administration',
        icon: 'admin',
        items: [
            { label: 'Overview', title: 'Overview', icon: 'overview', permission: null },
            { label: 'Users', title: 'User Management', icon: 'users', permission: 'core.users.view' },
            { label: 'Roles', title: 'Role Management', icon: 'roles', permission: 'core.roles.view' },
            { label: 'Modules', title: 'Module Management', icon: 'modules', permission: 'core.modules.view' },
            { label: 'Permissions', title: 'Permission Management', icon: 'permissions', permission: 'core.permissions.view' },
            { label: 'Audit log', title: 'Audit Logs', icon: 'audit', permission: 'core.audit-logs.view' },
            { label: 'Settings', title: 'Settings', icon: 'settings', permission: 'core.settings.view' },
        ],
    },
    {
        key: 'hrms',
        title: 'HRMS',
        icon: 'users',
        items: [
            { label: 'HRMS Dashboard', title: 'Dashboard', icon: 'overview', permission: 'hrms.dashboard.view' },
            { label: 'HRMS Organization', title: 'Organization', icon: 'bank', permission: 'hrms.companies.view' },
            { label: 'HRMS Employees', title: 'Employees', icon: 'users', permission: 'hrms.employees.view' },
            { label: 'HRMS Recruitment', title: 'Recruitment', icon: 'users', permission: 'hrms.job-requisitions.view' },
            { label: 'HRMS Onboarding', title: 'Onboarding', icon: 'audit', permission: 'hrms.onboarding.view' },
            { label: 'HRMS Attendance', title: 'Attendance', icon: 'audit', permission: 'hrms.attendance.view' },
            { label: 'HRMS Shifts', title: 'Shift & Roster', icon: 'audit', permission: 'hrms.shifts.view' },
            { label: 'HRMS Payroll', title: 'Payroll', icon: 'bank', permission: 'hrms.payroll.view' },
            { label: 'HRMS Payslips', title: 'My Payslips', icon: 'bank', permission: 'hrms.payslips.view' },
            { label: 'HRMS Expenses', title: 'Expenses', icon: 'bank', permission: 'hrms.expenses.view' },
            { label: 'HRMS Performance', title: 'Performance', icon: 'overview', permission: 'hrms.performance.view' },
            { label: 'HRMS Training', title: 'Training', icon: 'users', permission: 'hrms.training.view' },
            { label: 'HRMS Documents', title: 'Documents', icon: 'audit', permission: 'hrms.documents.view' },
            { label: 'HRMS Separation', title: 'Separation', icon: 'lock', permission: 'hrms.separation.view' },
            { label: 'HRMS Leave', title: 'Leave', icon: 'overview', permission: 'hrms.leave-applications.view' },
            { label: 'HRMS Reports', title: 'Reports', icon: 'audit', permission: 'hrms.reports.view' },
            { label: 'HRMS Settings', title: 'Settings', icon: 'settings', permission: 'hrms.settings.view' },
            { label: 'HRMS Profile', title: 'My Profile', icon: 'overview', permission: 'hrms.profile.view' },
        ],
    },
];

export const flatNavigation = navigationGroups.flatMap((group) => group.items);

export function filterNavigationByPermission(groups, permissions) {
    return groups
        .map((group) => ({ ...group, items: group.items.filter((item) => !item.permission || permissions.includes(item.permission)) }))
        .filter((group) => group.items.length > 0);
}
