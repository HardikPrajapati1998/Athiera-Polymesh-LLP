<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\SalaryComponentRequest;
use App\Modules\HRMS\Http\Resources\SalaryComponentResource;
use App\Modules\HRMS\Models\SalaryComponent;
use App\Modules\HRMS\Services\SalaryComponentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalaryComponentController extends Controller
{
    public function __construct(private SalaryComponentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SalaryComponent::class);

        return SalaryComponentResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(SalaryComponentRequest $request): JsonResponse
    {
        return SalaryComponentResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(SalaryComponent $salaryComponent): SalaryComponentResource
    {
        $this->authorize('view', $salaryComponent);

        return SalaryComponentResource::make($this->service->show($salaryComponent));
    }

    public function update(SalaryComponentRequest $request, SalaryComponent $salaryComponent): SalaryComponentResource
    {
        return SalaryComponentResource::make($this->service->update($salaryComponent, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, SalaryComponent $salaryComponent): JsonResponse
    {
        $this->authorize('delete', $salaryComponent);
        $this->service->delete($salaryComponent, $request->user());

        return response()->json(['message' => 'Salary component deleted.']);
    }
}
