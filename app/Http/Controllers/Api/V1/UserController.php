<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Users\UserManagementService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignUserAccessRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Models\UserLoginEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(function ($nestedQuery) use ($search): void {
                    $nestedQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('employee_id', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('role_id'), fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($request->integer('role_id'))))
            ->when($request->has('is_active'), fn ($query) => $query->where('is_active', $request->boolean('is_active')))
            ->with('roles:id,name,slug')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request, UserManagementService $users): JsonResponse
    {
        $user = $users->create($request->validated(), $request->user());

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return UserResource::make($user->load(['roles.permissions', 'permissions']));
    }

    public function update(UpdateUserRequest $request, User $user, UserManagementService $users): UserResource
    {
        return UserResource::make($users->update($user, $request->validated(), $request->user()));
    }

    public function assignAccess(AssignUserAccessRequest $request, User $user, UserManagementService $users): UserResource
    {
        return UserResource::make($users->assignAccess(
            $user,
            $request->validated('role_ids'),
            $request->validated('direct_permissions'),
            $request->user(),
        ));
    }

    public function activate(Request $request, User $user, UserManagementService $users): UserResource
    {
        $this->authorize('activate', $user);

        return UserResource::make($users->setActive($user, true, $request->user()));
    }

    public function deactivate(Request $request, User $user, UserManagementService $users): UserResource
    {
        $this->authorize('deactivate', $user);

        return UserResource::make($users->setActive($user, false, $request->user()));
    }

    public function loginHistory(Request $request, User $user): JsonResponse
    {
        $this->authorize('loginHistory', $user);

        return response()->json(UserLoginEvent::query()
            ->whereBelongsTo($user)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }
}
