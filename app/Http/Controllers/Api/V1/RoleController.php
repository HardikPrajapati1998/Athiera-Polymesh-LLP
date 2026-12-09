<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Access\RoleService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\AssignRoleUsersRequest;
use App\Http\Requests\Access\CloneRoleRequest;
use App\Http\Requests\Access\StoreRoleRequest;
use App\Http\Requests\Access\UpdateRoleRequest;
use App\Http\Resources\Api\V1\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        return RoleResource::collection(Role::query()
            ->with('permissions:id,name,code,module,module_id,parent_permission_id,sort_order,is_active')
            ->withCount('users')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($nestedQuery) => $nestedQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 50), 1), 100)));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreRoleRequest $request, RoleService $roles): JsonResponse
    {
        $role = $roles->create($request->validated(), $request->user());

        return RoleResource::make($role)->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role): RoleResource
    {
        $this->authorize('view', $role);

        return RoleResource::make($role->load('permissions.moduleRecord')->loadCount('users'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRoleRequest $request, Role $role, RoleService $roles): RoleResource
    {
        return RoleResource::make($roles->update($role, $request->validated(), $request->user()));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Role $role, RoleService $roles): JsonResponse
    {
        $this->authorize('delete', $role);
        $roles->delete($role, $request->user());

        return response()->json([], 204);
    }

    public function clone(CloneRoleRequest $request, Role $role, RoleService $roles): JsonResponse
    {
        $clone = $roles->clone(
            $role,
            $request->validated('name'),
            $request->validated('slug'),
            $request->validated('description'),
            $request->user(),
        );

        return RoleResource::make($clone)->response()->setStatusCode(201);
    }

    public function assignUsers(AssignRoleUsersRequest $request, Role $role, RoleService $roles): RoleResource
    {
        return RoleResource::make($roles->assignUsers($role, $request->validated('user_ids'), $request->user()));
    }

    public function removeUsers(AssignRoleUsersRequest $request, Role $role, RoleService $roles): RoleResource
    {
        return RoleResource::make($roles->removeUsers($role, $request->validated('user_ids'), $request->user()));
    }
}
