<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DepartmentRequest;
use App\Modules\HRMS\Http\Resources\DepartmentResource;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Services\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DepartmentController extends Controller
{
    public function __construct(private DepartmentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);

        return DepartmentResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(DepartmentRequest $request): JsonResponse
    {
        return DepartmentResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Department $department): DepartmentResource
    {
        $this->authorize('view', $department);

        return DepartmentResource::make($this->service->show($department));
    }

    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        return DepartmentResource::make($this->service->update($department, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Department $department): JsonResponse
    {
        $this->authorize('delete', $department);
        $this->service->delete($department, $request->user());

        return response()->json(['message' => 'Department deleted.']);
    }
}
