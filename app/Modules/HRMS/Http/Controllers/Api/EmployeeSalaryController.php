<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\EmployeeSalaryRequest;
use App\Modules\HRMS\Http\Resources\EmployeeSalaryResource;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Services\EmployeeSalaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeSalaryController extends Controller
{
    public function __construct(private EmployeeSalaryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EmployeeSalary::class);

        return EmployeeSalaryResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(EmployeeSalaryRequest $request): JsonResponse
    {
        $this->authorize('create', EmployeeSalary::class);

        return EmployeeSalaryResource::make($this->service->revise($request->user(), $request->validated()))->response()->setStatusCode(201);
    }
}
