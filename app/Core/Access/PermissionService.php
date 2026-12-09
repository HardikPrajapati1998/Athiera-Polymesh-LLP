<?php

namespace App\Core\Access;

use App\Models\Module;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class PermissionService
{
    public function isRegistered(string $permissionCode): bool
    {
        if (app()->environment('testing')) {
            return $this->registeredPermissionQuery($permissionCode);
        }

        $version = $this->cacheVersion();

        return Cache::remember(
            "erp.access.registered.{$version}.{$permissionCode}",
            now()->addMinutes(5),
            fn (): bool => $this->registeredPermissionQuery($permissionCode),
        );
    }

    public function allows(User $user, string $permissionCode): bool
    {
        return $user->is_active && in_array($permissionCode, $this->permissionCodesFor($user), true);
    }

    /**
     * @return list<string>
     */
    public function permissionCodesFor(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        if (app()->environment('testing')) {
            return $this->resolvePermissionCodes($user);
        }

        $version = $this->cacheVersion();

        return Cache::remember(
            "erp.access.user.{$user->getKey()}.{$version}",
            now()->addMinutes(5),
            fn (): array => $this->resolvePermissionCodes($user),
        );
    }

    public function clearCache(): void
    {
        Cache::add('erp.access.cache.version', 0);
        Cache::increment('erp.access.cache.version');
    }

    public function isSuperAdministrator(User $user): bool
    {
        return $user->roles()
            ->where('roles.slug', 'erp-super-admin')
            ->where('roles.is_active', true)
            ->exists();
    }

    /**
     * @param  list<int>  $permissionIds
     * @return list<int>
     */
    public function assignablePermissionIds(array $permissionIds): array
    {
        if ($permissionIds === []) {
            return [];
        }

        return Permission::query()
            ->whereIn('id', $permissionIds)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('module_id')->orWhereIn('module_id', $this->activeModuleIds());
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<string>
     */
    private function resolvePermissionCodes(User $user): array
    {
        $activeModuleIds = $this->activeModuleIds();
        $permissionConstraint = function ($query) use ($activeModuleIds): void {
            $query->where('permissions.is_active', true)
                ->where(function ($moduleQuery) use ($activeModuleIds): void {
                    $moduleQuery->whereNull('permissions.module_id')->orWhereIn('permissions.module_id', $activeModuleIds);
                });
        };

        $rolePermissions = $user->roles()
            ->where('roles.is_active', true)
            ->with(['permissions' => $permissionConstraint])
            ->get()
            ->flatMap(fn ($role) => $role->permissions->pluck('code'))
            ->unique()
            ->mapWithKeys(fn (string $code): array => [$code => true]);

        $directPermissions = $user->permissions()
            ->where('permissions.is_active', true)
            ->where(function ($moduleQuery) use ($activeModuleIds): void {
                $moduleQuery->whereNull('permissions.module_id')->orWhereIn('permissions.module_id', $activeModuleIds);
            })
            ->get(['permissions.id', 'permissions.code', 'user_permissions.is_granted']);

        foreach ($directPermissions as $permission) {
            $rolePermissions->put($permission->code, (bool) $permission->pivot->is_granted);
        }

        return $rolePermissions
            ->filter()
            ->keys()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function activeModuleIds(): array
    {
        $modules = Module::query()->get(['id', 'parent_id', 'is_active'])->keyBy('id');
        $activeIds = [];

        foreach ($modules as $module) {
            $visitedIds = [];
            $ancestor = $module;
            $isActive = true;

            while ($ancestor !== null) {
                if (isset($visitedIds[$ancestor->getKey()]) || ! $ancestor->is_active) {
                    $isActive = false;

                    break;
                }

                $visitedIds[$ancestor->getKey()] = true;
                $ancestor = $ancestor->parent_id === null ? null : $modules->get($ancestor->parent_id);
            }

            if ($isActive) {
                $activeIds[] = (int) $module->getKey();
            }
        }

        return $activeIds;
    }

    private function cacheVersion(): int
    {
        Cache::add('erp.access.cache.version', 0);

        return (int) Cache::get('erp.access.cache.version', 0);
    }

    private function registeredPermissionQuery(string $permissionCode): bool
    {
        $activeModuleIds = $this->activeModuleIds();

        return Permission::query()
            ->where('code', $permissionCode)
            ->where('is_active', true)
            ->where(function ($query) use ($activeModuleIds): void {
                $query->whereNull('module_id')->orWhereIn('module_id', $activeModuleIds);
            })
            ->exists();
    }
}
