<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\EmployeeGradeRequest;
use App\Modules\HRMS\Http\Resources\EmployeeGradeResource;
use App\Modules\HRMS\Models\EmployeeGrade;
use App\Modules\HRMS\Services\EmployeeGradeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeGradeController extends Controller
{
    public function __construct(private EmployeeGradeService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EmployeeGrade::class);

        return EmployeeGradeResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(EmployeeGradeRequest $request): JsonResponse
    {
        return EmployeeGradeResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(EmployeeGrade $grade): EmployeeGradeResource
    {
        $this->authorize('view', $grade);

        return EmployeeGradeResource::make($this->service->show($grade));
    }

    public function update(EmployeeGradeRequest $request, EmployeeGrade $grade): EmployeeGradeResource
    {
        return EmployeeGradeResource::make($this->service->update($grade, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, EmployeeGrade $grade): JsonResponse
    {
        $this->authorize('delete', $grade);
        $this->service->delete($grade, $request->user());

        return response()->json(['message' => 'Grade deleted.']);
    }
}
