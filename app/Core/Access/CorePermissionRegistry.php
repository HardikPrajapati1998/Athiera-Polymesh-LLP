<?php

namespace App\Core\Access;

final class CorePermissionRegistry
{
    /**
     * @return array<string, array{name: string, module: string, description: string}>
     */
    public static function permissions(): array
    {
        return [
            'core.dashboard.view' => ['name' => 'View ERP dashboard', 'module' => 'core', 'description' => 'View the ERP dashboard.'],
            'core.users.view' => ['name' => 'View users', 'module' => 'core', 'description' => 'List users and view user profiles.'],
            'core.users.create' => ['name' => 'Create users', 'module' => 'core', 'description' => 'Create ERP user accounts.'],
            'core.users.update' => ['name' => 'Update users', 'module' => 'core', 'description' => 'Update ERP user profiles.'],
            'core.users.activate' => ['name' => 'Activate users', 'module' => 'core', 'description' => 'Activate a deactivated ERP account.'],
            'core.users.deactivate' => ['name' => 'Deactivate users', 'module' => 'core', 'description' => 'Deactivate an ERP account.'],
            'core.users.assign-access' => ['name' => 'Assign user access', 'module' => 'core', 'description' => 'Assign roles and direct permissions to users.'],
            'core.users.login-history' => ['name' => 'View login history', 'module' => 'core', 'description' => 'View recorded login events.'],
            'core.roles.view' => ['name' => 'View roles', 'module' => 'core', 'description' => 'List and view ERP roles.'],
            'core.roles.create' => ['name' => 'Create roles', 'module' => 'core', 'description' => 'Create ERP roles.'],
            'core.roles.update' => ['name' => 'Update roles', 'module' => 'core', 'description' => 'Update non-system ERP roles.'],
            'core.roles.delete' => ['name' => 'Delete roles', 'module' => 'core', 'description' => 'Delete non-system ERP roles.'],
            'core.roles.assign-permissions' => ['name' => 'Assign role permissions', 'module' => 'core', 'description' => 'Assign registered permissions to roles.'],
            'core.permissions.view' => ['name' => 'View permissions', 'module' => 'core', 'description' => 'List and view registered permissions.'],
            'core.permissions.create' => ['name' => 'Create permissions', 'module' => 'core', 'description' => 'Register permission keys.'],
            'core.permissions.update' => ['name' => 'Update permissions', 'module' => 'core', 'description' => 'Update permission metadata.'],
            'core.permissions.deactivate' => ['name' => 'Deactivate permissions', 'module' => 'core', 'description' => 'Deactivate a permission key.'],
            'core.modules.view' => ['name' => 'View modules', 'module' => 'core', 'description' => 'View ERP modules and their registered permissions.'],
            'core.modules.create' => ['name' => 'Create modules', 'module' => 'core', 'description' => 'Register ERP modules and submodules.'],
            'core.modules.update' => ['name' => 'Update modules', 'module' => 'core', 'description' => 'Update ERP module metadata and hierarchy.'],
            'core.modules.deactivate' => ['name' => 'Deactivate modules', 'module' => 'core', 'description' => 'Deactivate an ERP module and its effective access.'],
            'core.audit-logs.view' => ['name' => 'View audit logs', 'module' => 'core', 'description' => 'Review recorded ERP changes.'],
            'core.settings.view' => ['name' => 'View ERP settings', 'module' => 'core', 'description' => 'View non-secret ERP configuration.'],
            'core.settings.manage' => ['name' => 'Manage ERP settings', 'module' => 'core', 'description' => 'Create and update ERP configuration.'],
            'core.documents.create' => ['name' => 'Upload documents', 'module' => 'core', 'description' => 'Upload private ERP documents.'],
            'core.documents.view-all' => ['name' => 'View all documents', 'module' => 'core', 'description' => 'Browse documents uploaded by any user.'],
            'core.documents.delete' => ['name' => 'Delete any document', 'module' => 'core', 'description' => 'Delete documents uploaded by other users.'],
        ];
    }
}
