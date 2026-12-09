<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\SalaryAdvanceRequest;
use App\Modules\HRMS\Http\Resources\SalaryAdvanceResource;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Services\PayrollAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalaryAdvanceController extends Controller
{
    public function __construct(private PayrollAdjustmentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SalaryAdvance::class);

        return SalaryAdvanceResource::collection($this->service->advances($request->user(), $request->query()));
    }

    public function store(SalaryAdvanceRequest $request): JsonResponse
    {
        $this->authorize('create', SalaryAdvance::class);

        return SalaryAdvanceResource::make($this->service->createAdvance($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function close(Request $request, SalaryAdvance $advance): SalaryAdvanceResource
    {
        $this->authorize('update', SalaryAdvance::class);

        return SalaryAdvanceResource::make($this->service->closeAdvance($request->user(), $advance));
    }
}
