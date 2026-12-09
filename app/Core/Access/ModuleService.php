<?php

namespace App\Core\Access;

use App\Core\Audit\AuditLogger;
use App\Models\Module;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleService
{
    public function __construct(private AuditLogger $auditLogger, private PermissionService $permissions) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor): Module
    {
        $module = DB::transaction(function () use ($data, $actor): Module {
            $this->assertValidParent($data['parent_id'] ?? null);
            $module = Module::query()->create($data);
            $this->auditLogger->record($actor, 'core.module.created', $module, [], $module->only([
                'parent_id', 'name', 'code', 'description', 'icon', 'route_prefix', 'sort_order', 'is_active',
            ]));

            return $module;
        });

        $this->permissions->clearCache();

        return $module;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Module $module, array $data, ?User $actor): Module
    {
        if ($module->code === 'core' && (isset($data['code']) || ! empty($data['parent_id']) || (array_key_exists('is_active', $data) && ! (bool) $data['is_active']))) {
            throw new AuthorizationException('The core module identity and access cannot be changed.');
        }

        $module = DB::transaction(function () use ($module, $data, $actor): Module {
            if (array_key_exists('parent_id', $data)) {
                $this->assertValidParent($data['parent_id'], $module);
            }

            $oldValues = $module->only([
                'parent_id', 'name', 'code', 'description', 'icon', 'route_prefix', 'sort_order', 'is_active',
            ]);
            $module->update($data);
            $module->refresh();

            $this->auditLogger->record($actor, 'core.module.updated', $module, $oldValues, $module->only(array_keys($oldValues)));

            return $module;
        });

        $this->permissions->clearCache();

        return $module;
    }

    public function deactivate(Module $module, ?User $actor): Module
    {
        $module = DB::transaction(function () use ($module, $actor): Module {
            $wasActive = $module->is_active;
            $module->forceFill(['is_active' => false])->save();
            $this->auditLogger->record($actor, 'core.module.deactivated', $module, ['is_active' => $wasActive], ['is_active' => false]);

            return $module->refresh();
        });

        $this->permissions->clearCache();

        return $module;
    }

    private function assertValidParent(?int $parentId, ?Module $module = null): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = Module::query()->find($parentId);

        if ($parent === null || ! $parent->is_active) {
            throw ValidationException::withMessages(['parent_id' => 'The parent module must exist and be active.']);
        }

        if ($module === null) {
            return;
        }

        $visitedIds = [$module->getKey() => true];

        while ($parent !== null) {
            if (isset($visitedIds[$parent->getKey()])) {
                throw ValidationException::withMessages(['parent_id' => 'A module cannot be moved beneath itself or one of its descendants.']);
            }

            $visitedIds[$parent->getKey()] = true;
            $parent = $parent->parent_id === null ? null : Module::query()->find($parent->parent_id);
        }
    }
}
