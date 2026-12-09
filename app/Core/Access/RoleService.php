<?php

namespace App\Core\Access;

use App\Core\Audit\AuditLogger;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function __construct(private AuditLogger $auditLogger, private PermissionService $permissionService) {}

    /**
     * @param  array{name: string, slug: string, description?: string|null, is_active?: bool, permission_ids?: list<int>}  $data
     */
    public function create(array $data, ?User $actor): Role
    {
        $permissionIds = $data['permission_ids'] ?? [];
        $this->assertAssignablePermissions($permissionIds, $actor);

        $role = DB::transaction(function () use ($data, $actor, $permissionIds): Role {
            unset($data['permission_ids']);
            $role = Role::query()->create($data);
            $role->permissions()->sync($permissionIds);
            $this->auditLogger->record($actor, 'core.role.created', $role, [], [
                'name' => $role->name,
                'slug' => $role->slug,
                'permission_ids' => array_values($permissionIds),
            ]);

            return $role->load('permissions');
        });

        $this->permissionService->clearCache();

        return $role;
    }

    /**
     * @param  array{name?: string, slug?: string, description?: string|null, is_active?: bool, permission_ids?: list<int>}  $data
     */
    public function update(Role $role, array $data, ?User $actor): Role
    {
        if ($role->is_system) {
            throw new AuthorizationException('System roles cannot be modified.');
        }

        $permissionIds = $data['permission_ids'] ?? null;

        if ($permissionIds !== null) {
            $this->assertAssignablePermissions($permissionIds, $actor);
        }

        $updatedRole = DB::transaction(function () use ($role, $data, $actor, $permissionIds): Role {
            unset($data['permission_ids']);
            $oldValues = [
                'name' => $role->name,
                'slug' => $role->slug,
                'is_active' => $role->is_active,
                'permission_ids' => $role->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all(),
            ];

            $role->update($data);

            if ($permissionIds !== null) {
                $role->permissions()->sync($permissionIds);
            }

            $role->refresh();
            $this->auditLogger->record($actor, 'core.role.updated', $role, $oldValues, [
                'name' => $role->name,
                'slug' => $role->slug,
                'is_active' => $role->is_active,
                'permission_ids' => $permissionIds,
            ]);

            return $role->load('permissions');
        });

        $this->permissionService->clearCache();

        return $updatedRole;
    }

    public function clone(Role $source, ?string $name, ?string $slug, ?string $description, ?User $actor): Role
    {
        $sourcePermissionIds = $source->permissions()->pluck('permissions.id')->map(fn ($id): int => (int) $id)->all();
        $permissionIds = $this->permissionService->assignablePermissionIds($sourcePermissionIds);
        $this->assertAssignablePermissions($permissionIds, $actor);

        $clone = DB::transaction(function () use ($source, $name, $slug, $description, $actor, $permissionIds): Role {
            $name ??= 'Copy of '.$source->name;
            $slug ??= Str::slug($name) ?: 'role-copy';
            $baseSlug = $slug;
            $suffix = 2;

            while (Role::query()->where('slug', $slug)->exists()) {
                $slug = Str::limit($baseSlug, 114, '').'-'.$suffix;
                $suffix++;
            }

            $clone = Role::query()->create([
                'name' => $name,
                'slug' => $slug,
                'description' => $description ?? $source->description,
                'is_system' => false,
                'is_active' => true,
            ]);
            $clone->permissions()->sync($permissionIds);
            $this->auditLogger->record($actor, 'core.role.cloned', $clone, [], [
                'source_role_id' => $source->getKey(),
                'permission_ids' => $clone->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all(),
            ]);

            return $clone->load('permissions');
        });

        $this->permissionService->clearCache();

        return $clone;
    }

    /**
     * @param  list<int>  $userIds
     */
    public function assignUsers(Role $role, array $userIds, ?User $actor): Role
    {
        if (! $role->is_active) {
            throw ValidationException::withMessages(['role_id' => 'Inactive roles cannot be assigned.']);
        }

        if ($actor === null || in_array((int) $actor->getKey(), array_map('intval', $userIds), true)) {
            throw ValidationException::withMessages(['user_ids' => 'You cannot assign roles to your own account.']);
        }

        if (User::query()->whereIn('id', $userIds)->where('is_active', false)->exists()) {
            throw ValidationException::withMessages(['user_ids' => 'Roles can only be assigned to active users.']);
        }

        if (! $this->isSuperAdministrator($actor)) {
            if ($role->is_system) {
                throw new AuthorizationException('Only the ERP Super Admin can assign a system role.');
            }

            $hasSystemRole = User::query()
                ->whereIn('id', $userIds)
                ->whereHas('roles', fn ($query) => $query->where('roles.slug', 'erp-super-admin'))
                ->exists();

            if ($hasSystemRole) {
                throw new AuthorizationException('Only the ERP Super Admin can change access for a Super Admin account.');
            }

            $rolePermissionCodes = $role->permissions()
                ->where('permissions.is_active', true)
                ->pluck('permissions.code')
                ->all();
            $unassignableCodes = array_diff($rolePermissionCodes, $this->permissionService->permissionCodesFor($actor));

            if ($unassignableCodes !== []) {
                throw new AuthorizationException('You cannot assign a role with permissions you do not hold.');
            }
        }

        $assignedRole = DB::transaction(function () use ($role, $userIds, $actor): Role {
            $role->users()->syncWithoutDetaching(collect($userIds)
                ->mapWithKeys(fn (int $userId): array => [$userId => ['assigned_by' => $actor?->getKey()]])
                ->all());

            $this->auditLogger->record($actor, 'core.role.users-assigned', $role, [], [
                'user_ids' => array_values($userIds),
            ]);

            return $role->loadCount('users')->load('permissions');
        });

        $this->permissionService->clearCache();

        return $assignedRole;
    }

    /**
     * @param  list<int>  $userIds
     */
    public function removeUsers(Role $role, array $userIds, ?User $actor): Role
    {
        if ($actor === null || in_array((int) $actor->getKey(), array_map('intval', $userIds), true)) {
            throw ValidationException::withMessages(['user_ids' => 'You cannot change role assignments on your own account.']);
        }

        if ($role->is_system && ! $this->isSuperAdministrator($actor)) {
            throw new AuthorizationException('Only the ERP Super Admin can change a system role assignment.');
        }

        $updatedRole = DB::transaction(function () use ($role, $userIds, $actor): Role {
            if ($role->slug === 'erp-super-admin') {
                $role->newQuery()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();
                $remainingActiveUsers = $role->users()
                    ->where('users.is_active', true)
                    ->whereNotIn('users.id', $userIds)
                    ->count();

                if ($remainingActiveUsers === 0) {
                    throw ValidationException::withMessages(['user_ids' => 'The last active Super Admin assignment cannot be removed.']);
                }
            }

            $role->users()->detach($userIds);
            $this->auditLogger->record($actor, 'core.role.users-removed', $role, [], ['user_ids' => array_values($userIds)]);

            return $role->loadCount('users')->load('permissions');
        });

        $this->permissionService->clearCache();

        return $updatedRole;
    }

    public function delete(Role $role, ?User $actor): void
    {
        if ($role->is_system || $role->users()->exists()) {
            throw new AuthorizationException('System roles and roles assigned to users cannot be deleted.');
        }

        DB::transaction(function () use ($role, $actor): void {
            $this->auditLogger->record($actor, 'core.role.deleted', $role, [
                'name' => $role->name,
                'slug' => $role->slug,
            ]);
            $role->delete();
        });

        $this->permissionService->clearCache();
    }

    /**
     * @param  list<int>  $permissionIds
     */
    private function assertAssignablePermissions(array $permissionIds, ?User $actor): void
    {
        if (count(array_unique($permissionIds)) !== count($permissionIds)) {
            throw ValidationException::withMessages(['permission_ids' => 'Permission assignments must not contain duplicates.']);
        }

        $assignableIds = $this->permissionService->assignablePermissionIds($permissionIds);

        if (count($assignableIds) !== count($permissionIds)) {
            throw ValidationException::withMessages(['permission_ids' => 'All assigned permissions must be active and belong to active modules.']);
        }

        if ($actor === null || $this->isSuperAdministrator($actor) || $permissionIds === []) {
            return;
        }

        $requestedCodes = Permission::query()->whereIn('id', $permissionIds)->pluck('code')->all();
        $unassignableCodes = array_diff($requestedCodes, $this->permissionService->permissionCodesFor($actor));

        if ($unassignableCodes !== []) {
            throw new AuthorizationException('You cannot assign permissions you do not hold.');
        }
    }

    private function isSuperAdministrator(User $user): bool
    {
        return $this->permissionService->isSuperAdministrator($user);
    }
}
