<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Access\ModuleService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\StoreModuleRequest;
use App\Http\Requests\Access\UpdateModuleRequest;
use App\Http\Resources\Api\V1\ModuleResource;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ModuleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Module::class);

        return ModuleResource::collection(Module::query()
            ->with(['permissions' => fn ($query) => $query->orderBy('sort_order')->orderBy('code')])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($nestedQuery) => $nestedQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get());
    }

    public function store(StoreModuleRequest $request, ModuleService $modules): JsonResponse
    {
        return ModuleResource::make($modules->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Module $module): ModuleResource
    {
        $this->authorize('view', $module);

        return ModuleResource::make($module->load('permissions'));
    }

    public function update(UpdateModuleRequest $request, Module $module, ModuleService $modules): ModuleResource
    {
        return ModuleResource::make($modules->update($module, $request->validated(), $request->user()));
    }

    public function deactivate(Request $request, Module $module, ModuleService $modules): JsonResponse
    {
        $this->authorize('deactivate', $module);
        $modules->deactivate($module, $request->user());

        return response()->json(['message' => 'Module deactivated.']);
    }
}
