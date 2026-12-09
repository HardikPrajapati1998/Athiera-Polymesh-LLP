<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\LeavePolicyRequest;
use App\Modules\HRMS\Http\Resources\LeavePolicyResource;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Services\LeavePolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeavePolicyController extends Controller
{
    public function __construct(private LeavePolicyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LeavePolicy::class);

        return LeavePolicyResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(LeavePolicyRequest $request): JsonResponse
    {
        return LeavePolicyResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(LeavePolicy $leavePolicy): LeavePolicyResource
    {
        $this->authorize('view', $leavePolicy);

        return LeavePolicyResource::make($this->service->show($leavePolicy));
    }

    public function update(LeavePolicyRequest $request, LeavePolicy $leavePolicy): LeavePolicyResource
    {
        return LeavePolicyResource::make($this->service->update($leavePolicy, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, LeavePolicy $leavePolicy): JsonResponse
    {
        $this->authorize('delete', $leavePolicy);
        $this->service->delete($leavePolicy, $request->user());

        return response()->json(['message' => 'Leave policy deleted.']);
    }
}
