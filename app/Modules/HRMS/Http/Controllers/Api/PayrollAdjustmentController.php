<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\PayrollAdjustmentRequest;
use App\Modules\HRMS\Http\Resources\PayrollAdjustmentResource;
use App\Modules\HRMS\Models\PayrollAdjustment;
use App\Modules\HRMS\Services\PayrollAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PayrollAdjustmentController extends Controller
{
    public function __construct(private PayrollAdjustmentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PayrollAdjustment::class);

        return PayrollAdjustmentResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(PayrollAdjustmentRequest $request): JsonResponse
    {
        $this->authorize('create', PayrollAdjustment::class);

        return PayrollAdjustmentResource::make($this->service->create($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, PayrollAdjustment $adjustment): JsonResponse
    {
        $this->authorize('delete', PayrollAdjustment::class);
        $this->service->delete($request->user(), $adjustment);

        return response()->json(['message' => 'Adjustment deleted.']);
    }
}
