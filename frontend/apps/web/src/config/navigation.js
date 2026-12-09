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
];

export const flatNavigation = navigationGroups.flatMap((group) => group.items);

export function filterNavigationByPermission(groups, permissions) {
    return groups
        .map((group) => ({ ...group, items: group.items.filter((item) => !item.permission || permissions.includes(item.permission)) }))
        .filter((group) => group.items.length > 0);
}
