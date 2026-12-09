<?php

namespace Database\Seeders;

use App\Core\Access\PermissionService;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Modules\HRMS\Access\HrmsPermissionRegistry;
use Illuminate\Database\Seeder;

/**
 * Registers the HRMS module tree, its permissions and the default HR roles. Safe to re-run:
 * roles that already have permissions keep their customised grants; permissions newly introduced by a run are added to the roles whose defaults include them, and to the Super Admin role.
 */
class HrmsAccessSeeder extends Seeder
{
    public function run(): void
    {
        $root = Module::query()->firstOrCreate(
            ['code' => HrmsPermissionRegistry::MODULE_CODE],
            ['name' => 'HRMS', 'description' => 'Human resource management.', 'icon' => 'users', 'sort_order' => 10, 'is_active' => true],
        );

        $subModuleIds = [];
        $order = 0;

        foreach (HrmsPermissionRegistry::subModules() as $key => $subModule) {
            $subModuleIds[$key] = Module::query()->firstOrCreate(
                ['code' => HrmsPermissionRegistry::MODULE_CODE.'.'.$key],
                ['parent_id' => $root->getKey(), 'name' => $subModule['name'], 'icon' => $subModule['icon'], 'sort_order' => $order++, 'is_active' => true],
            )->getKey();
        }

        $newPermissionIds = [];

        foreach (HrmsPermissionRegistry::permissions() as $code => $attributes) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                    'module' => $attributes['module'],
                    'module_id' => $subModuleIds[$attributes['sub_module']],
                    'is_active' => true,
                ],
            );

            if ($permission->wasRecentlyCreated) {
                $newPermissionIds[] = $permission->getKey();
            }
        }

        $codes = array_keys(HrmsPermissionRegistry::permissions());
        $permissionIdsByCode = Permission::query()->whereIn('code', $codes)->pluck('id', 'code');

        foreach (HrmsPermissionRegistry::roles() as $slug => $definition) {
            $role = Role::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $definition['name'], 'description' => $definition['description'], 'is_system' => false, 'is_active' => true],
            );

            $granted = $permissionIdsByCode->only(HrmsPermissionRegistry::resolveGrants($definition['grants'], $codes));

            if ($role->wasRecentlyCreated || ! $role->permissions()->exists()) {
                $role->permissions()->sync($granted->values()->all());
            } else {
                // Roles keep their customised grants; only permissions introduced by this run are added.
                $role->permissions()->syncWithoutDetaching($granted->filter(fn (int $id): bool => in_array($id, $newPermissionIds, true))->values()->all());
            }
        }

        $superAdmin = Role::query()->where('slug', 'erp-super-admin')->first();

        if ($superAdmin !== null && $newPermissionIds !== []) {
            $superAdmin->permissions()->syncWithoutDetaching($newPermissionIds);
        }

        app(PermissionService::class)->clearCache();
    }
}
