<?php

namespace App\Core\Users;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function __construct(private AuditLogger $auditLogger, private PermissionService $permissionService) {}

    /**
     * @param  array{name: string, email: string, password: string, employee_id?: string|null}  $data
     */
    public function create(array $data, ?User $actor): User
    {
        $data['email'] = Str::lower(trim($data['email']));

        return DB::transaction(function () use ($data, $actor): User {
            $user = User::query()->create($data);
            $this->auditLogger->record($actor, 'core.user.created', $user, [], [
                'name' => $user->name,
                'email' => $user->email,
                'employee_id' => $user->employee_id,
            ]);

            return $user;
        });
    }

    /**
     * @param  array{name?: string, email?: string, employee_id?: string|null}  $data
     */
    public function update(User $user, array $data, ?User $actor): User
    {
        if (isset($data['email'])) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        return DB::transaction(function () use ($user, $data, $actor): User {
            $oldValues = $user->only(['name', 'email', 'employee_id']);
            $user->update($data);
            $user->refresh();

            $this->auditLogger->record($actor, 'core.user.updated', $user, $oldValues, $user->only(['name', 'email', 'employee_id']));

            return $user;
        });
    }

    /**
     * @param  list<int>  $roleIds
     * @param  list<array{permission_id: int, is_granted: bool}>  $directPermissions
     */
    public function assignAccess(User $user, array $roleIds, array $directPermissions, ?User $actor): User
    {
        $this->assertDelegatableAccess($user, $roleIds, $directPermissions, $actor);

        $updatedUser = DB::transaction(function () use ($user, $roleIds, $directPermissions, $actor): User {
            $oldRoleSlugs = $user->roles()->orderBy('roles.slug')->pluck('roles.slug')->all();
            $oldPermissions = $user->permissions()
                ->orderBy('permissions.code')
                ->get(['permissions.code', 'user_permissions.is_granted'])
                ->map(fn ($permission): array => [
                    'code' => $permission->code,
                    'is_granted' => (bool) $permission->pivot->is_granted,
                ])
                ->all();
            $roles = collect($roleIds)
                ->mapWithKeys(fn (int $roleId): array => [$roleId => ['assigned_by' => $actor?->getKey()]])
                ->all();
            $permissions = collect($directPermissions)
                ->mapWithKeys(fn (array $permission): array => [
                    $permission['permission_id'] => [
                        'is_granted' => $permission['is_granted'],
                        'assigned_by' => $actor?->getKey(),
                    ],
                ])
                ->all();

            $user->roles()->sync($roles);
            $user->permissions()->sync($permissions);

            $this->auditLogger->record($actor, 'core.user.access.updated', $user, [
                'roles' => $oldRoleSlugs,
                'permissions' => $oldPermissions,
            ], [
                'role_ids' => array_values($roleIds),
                'direct_permissions' => $directPermissions,
            ]);

            return $user->refresh()->load(['roles.permissions.moduleRecord', 'permissions.moduleRecord']);
        });

        $this->permissionService->clearCache();

        return $updatedUser;
    }

    public function setActive(User $user, bool $isActive, ?User $actor): User
    {
        $updatedUser = DB::transaction(function () use ($user, $isActive, $actor): User {
            if (! $isActive && $user->roles()->where('roles.slug', 'erp-super-admin')->exists()) {
                if ($actor === null || ! $this->permissionService->isSuperAdministrator($actor)) {
                    throw new AuthorizationException('Only the ERP Super Admin can deactivate a Super Admin account.');
                }

                $superAdminRole = Role::query()->where('slug', 'erp-super-admin')->lockForUpdate()->first();
                $remainingActiveSuperAdmins = $superAdminRole?->users()
                    ->where('users.is_active', true)
                    ->where('users.id', '!=', $user->getKey())
                    ->count() ?? 0;

                if ($remainingActiveSuperAdmins === 0) {
                    throw ValidationException::withMessages(['user' => 'The last active Super Admin account cannot be deactivated.']);
                }
            }

            $wasActive = $user->is_active;
            $user->forceFill([
                'is_active' => $isActive,
                'deactivated_at' => $isActive ? null : now(),
            ])->save();

            if (! $isActive) {
                $user->tokens()->delete();
            }

            $this->auditLogger->record($actor, $isActive ? 'core.user.activated' : 'core.user.deactivated', $user, [
                'is_active' => $wasActive,
            ], [
                'is_active' => $isActive,
            ]);

            return $user->refresh();
        });

        $this->permissionService->clearCache();

        return $updatedUser;
    }

    /**
     * @param  list<int>  $roleIds
     * @param  list<array{permission_id: int, is_granted: bool}>  $directPermissions
     */
    private function assertDelegatableAccess(User $subject, array $roleIds, array $directPermissions, ?User $actor): void
    {
        if ($actor === null) {
            throw new AuthorizationException;
        }

        if ($subject->roles()->where('roles.slug', 'erp-super-admin')->exists() && ! $this->permissionService->isSuperAdministrator($actor)) {
            throw new AuthorizationException('Only the ERP Super Admin can change access for a Super Admin account.');
        }

        if ($subject->roles()->where('roles.slug', 'erp-super-admin')->exists()) {
            $superAdminRoleId = Role::query()->where('slug', 'erp-super-admin')->value('id');

            if (! in_array((int) $superAdminRoleId, array_map('intval', $roleIds), true)) {
                throw new AuthorizationException('A Super Admin account cannot lose its protected system role.');
            }
        }

        $roles = Role::query()->whereIn('id', $roleIds)->where('is_active', true)->with('permissions')->get();

        if ($roles->count() !== count(array_unique($roleIds))) {
            throw ValidationException::withMessages(['role_ids' => 'Every assigned role must exist and be active.']);
        }

        $permissionIds = array_column($directPermissions, 'permission_id');

        if (count($this->permissionService->assignablePermissionIds($permissionIds)) !== count(array_unique($permissionIds))) {
            throw ValidationException::withMessages(['direct_permissions' => 'Direct permissions must be active and belong to active modules.']);
        }

        if ($this->permissionService->isSuperAdministrator($actor)) {
            return;
        }

        if ($roles->contains(fn (Role $role): bool => $role->is_system)) {
            throw new AuthorizationException('Only the ERP Super Admin can assign a system role.');
        }

        $actorPermissionCodes = $this->permissionService->permissionCodesFor($actor);
        $rolePermissionCodes = $roles->flatMap(fn (Role $role) => $role->permissions
            ->where('is_active', true)
            ->pluck('code'))
            ->all();
        $grantedPermissionIds = collect($directPermissions)
            ->filter(fn (array $permission): bool => (bool) $permission['is_granted'])
            ->pluck('permission_id');
        $directPermissionCodes = Permission::query()->whereIn('id', $grantedPermissionIds)->pluck('code')->all();
        $unassignableCodes = array_diff(array_unique([...$rolePermissionCodes, ...$directPermissionCodes]), $actorPermissionCodes);

        if ($unassignableCodes !== []) {
            throw new AuthorizationException('You cannot grant permissions you do not hold.');
        }
    }
}
