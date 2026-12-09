<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\LeaveTypeRequest;
use App\Modules\HRMS\Http\Resources\LeaveTypeResource;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Services\LeaveTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveTypeController extends Controller
{
    public function __construct(private LeaveTypeService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LeaveType::class);

        return LeaveTypeResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(LeaveTypeRequest $request): JsonResponse
    {
        return LeaveTypeResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(LeaveType $leaveType): LeaveTypeResource
    {
        $this->authorize('view', $leaveType);

        return LeaveTypeResource::make($this->service->show($leaveType));
    }

    public function update(LeaveTypeRequest $request, LeaveType $leaveType): LeaveTypeResource
    {
        return LeaveTypeResource::make($this->service->update($leaveType, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, LeaveType $leaveType): JsonResponse
    {
        $this->authorize('delete', $leaveType);
        $this->service->delete($leaveType, $request->user());

        return response()->json(['message' => 'Leave type deleted.']);
    }
}
