<?php

namespace Database\Seeders;

use App\Core\Access\PermissionService;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Modules\ERP\Access\ErpPermissionRegistry;
use Illuminate\Database\Seeder;

/**
 * Registers the manufacturing ERP module tree, its permissions and the default ERP roles. Safe to re-run:
 * roles that already have permissions keep their customised grants; permissions newly introduced by a run are added to the roles whose defaults include them, and to the Super Admin role.
 */
class ErpAccessSeeder extends Seeder
{
    public function run(): void
    {
        $root = Module::query()->firstOrCreate(
            ['code' => ErpPermissionRegistry::MODULE_CODE],
            ['name' => 'Manufacturing ERP', 'description' => 'Leno bag manufacturing: sales, purchase, inventory, production, quality, maintenance, dispatch and costing.', 'icon' => 'modules', 'sort_order' => 20, 'is_active' => true],
        );

        $subModuleIds = [];
        $order = 0;

        foreach (ErpPermissionRegistry::subModules() as $key => $subModule) {
            $subModuleIds[$key] = Module::query()->firstOrCreate(
                ['code' => ErpPermissionRegistry::MODULE_CODE.'.'.$key],
                ['parent_id' => $root->getKey(), 'name' => $subModule['name'], 'icon' => $subModule['icon'], 'sort_order' => $order++, 'is_active' => true],
            )->getKey();
        }

        $newPermissionIds = [];

        foreach (ErpPermissionRegistry::permissions() as $code => $attributes) {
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

        $codes = array_keys(ErpPermissionRegistry::permissions());
        $permissionIdsByCode = Permission::query()->whereIn('code', $codes)->pluck('id', 'code');

        foreach (ErpPermissionRegistry::roles() as $slug => $definition) {
            $role = Role::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $definition['name'], 'description' => $definition['description'], 'is_system' => false, 'is_active' => true],
            );

            $granted = $permissionIdsByCode->only(ErpPermissionRegistry::resolveGrants($definition['grants'], $codes));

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
