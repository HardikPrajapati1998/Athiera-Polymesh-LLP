<?php

namespace Database\Seeders;

use App\Core\Access\CorePermissionRegistry;
use App\Core\Access\PermissionService;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class CoreAccessSeeder extends Seeder
{
    public function run(): void
    {
        $module = Module::query()->firstOrCreate(
            ['code' => 'core'],
            ['name' => 'ERP Core', 'description' => 'Core identity, access, and configuration.', 'sort_order' => 0, 'is_active' => true],
        );

        $newPermissionIds = [];

        foreach (CorePermissionRegistry::permissions() as $code => $attributes) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                $attributes + ['module' => $module->code, 'module_id' => $module->getKey(), 'is_active' => true],
            );

            if ($permission->wasRecentlyCreated) {
                $newPermissionIds[] = $permission->getKey();
            }
        }

        $permissionIds = Permission::query()
            ->whereIn('code', array_keys(CorePermissionRegistry::permissions()))
            ->pluck('id');

        foreach ([
            ['name' => 'ERP Super Admin', 'slug' => 'erp-super-admin'],
            ['name' => 'ERP Admin', 'slug' => 'erp-admin'],
        ] as $roleData) {
            $role = Role::query()->firstOrCreate(
                ['slug' => $roleData['slug']],
                $roleData + ['description' => 'System role managed through ERP Core.', 'is_system' => true, 'is_active' => true],
            );

            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync($permissionIds);
            } elseif ($role->slug === 'erp-super-admin' && $newPermissionIds !== []) {
                $role->permissions()->syncWithoutDetaching($newPermissionIds);
            }
        }

        foreach ([
            ['name' => 'HR Manager', 'slug' => 'hr-manager'],
            ['name' => 'HR Executive', 'slug' => 'hr-executive'],
            ['name' => 'Accountant', 'slug' => 'accountant'],
            ['name' => 'Sales Manager', 'slug' => 'sales-manager'],
            ['name' => 'Employee', 'slug' => 'employee'],
        ] as $roleData) {
            Role::query()->firstOrCreate(
                ['slug' => $roleData['slug']],
                $roleData + ['description' => 'Starter role. Assign module permissions to match this position.', 'is_system' => false, 'is_active' => true],
            );
        }

        if ($newPermissionIds !== []) {
            app(PermissionService::class)->clearCache();
        }
    }
}
