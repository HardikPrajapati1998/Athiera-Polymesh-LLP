<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\StorePermissionRequest;
use App\Http\Requests\Access\UpdatePermissionRequest;
use App\Http\Resources\Api\V1\PermissionResource;
use App\Models\Module;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PermissionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Permission::class);

        return PermissionResource::collection(Permission::query()
            ->when($request->filled('module'), fn ($query) => $query->where('module', $request->string('module')->toString()))
            ->with('moduleRecord')
            ->orderBy('module')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate(min(max($request->integer('per_page', 50), 1), 100)));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePermissionRequest $request, AuditLogger $auditLogger, PermissionService $permissionService): JsonResponse
    {
        $permission = DB::transaction(function () use ($request, $auditLogger): Permission {
            $data = $request->validated();
            $module = isset($data['module_id'])
                ? Module::query()->findOrFail($data['module_id'])
                : Module::query()->firstOrCreate(
                    ['code' => $data['module']],
                    ['name' => Str::headline($data['module']), 'is_active' => true],
                );
            $module->wasRecentlyCreated && $auditLogger->record($request->user(), 'core.module.created', $module, [], $module->only(['name', 'code', 'is_active']));
            $data['module'] = $module->code;
            $data['module_id'] = $module->getKey();
            $permission = Permission::query()->create($data);
            $auditLogger->record($request->user(), 'core.permission.created', $permission, [], [
                'name' => $permission->name,
                'code' => $permission->code,
                'module_id' => $permission->module_id,
                'module' => $permission->module,
            ]);

            return $permission;
        });

        $permissionService->clearCache();

        return PermissionResource::make($permission->load('moduleRecord'))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Permission $permission): PermissionResource
    {
        $this->authorize('view', $permission);

        return PermissionResource::make($permission->load('moduleRecord'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePermissionRequest $request, Permission $permission, AuditLogger $auditLogger, PermissionService $permissionService): PermissionResource
    {
        DB::transaction(function () use ($request, $permission, $auditLogger): void {
            $data = $request->safe()->except(['code']);

            if (isset($data['module_id'])) {
                $module = Module::query()->findOrFail($data['module_id']);
                $data['module'] = $module->code;
            } elseif (isset($data['module'])) {
                $module = Module::query()->firstOrCreate(
                    ['code' => $data['module']],
                    ['name' => Str::headline($data['module']), 'is_active' => true],
                );
                $data['module_id'] = $module->getKey();
                $data['module'] = $module->code;
            }

            $oldValues = $permission->only(['name', 'module', 'module_id', 'parent_permission_id', 'sort_order', 'description', 'is_active']);
            $permission->update($data);
            $permission->refresh();
            $auditLogger->record($request->user(), 'core.permission.updated', $permission, $oldValues, $permission->only(array_keys($oldValues)));
        });

        $permissionService->clearCache();

        return PermissionResource::make($permission->refresh()->load('moduleRecord'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function deactivate(Request $request, Permission $permission, AuditLogger $auditLogger, PermissionService $permissionService): JsonResponse
    {
        $this->authorize('deactivate', $permission);
        DB::transaction(function () use ($request, $permission, $auditLogger): void {
            $wasActive = $permission->is_active;
            $permission->update(['is_active' => false]);
            $auditLogger->record($request->user(), 'core.permission.deactivated', $permission, ['is_active' => $wasActive], ['is_active' => false]);
        });
        $permissionService->clearCache();

        return response()->json(['message' => 'Permission deactivated.']);
    }
}
