<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ShiftAssignmentRequest;
use App\Modules\HRMS\Http\Requests\ShiftBulkAssignmentRequest;
use App\Modules\HRMS\Http\Resources\EmployeeShiftResource;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Services\ShiftAssignmentService;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftAssignmentController extends Controller
{
    public function __construct(private ShiftAssignmentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EmployeeShift::class);

        return EmployeeShiftResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(ShiftAssignmentRequest $request): JsonResponse
    {
        $this->authorize('create', EmployeeShift::class);
        $data = $request->validated();

        return EmployeeShiftResource::make($this->service->assign($request->user(), Employee::query()->findOrFail($data['employee_id']), Shift::query()->findOrFail($data['shift_id']), $data['effective_from'], $data['effective_to'] ?? null))->response()->setStatusCode(201);
    }

    public function bulk(ShiftBulkAssignmentRequest $request): JsonResponse
    {
        $this->authorize('create', EmployeeShift::class);
        $data = $request->validated();
        $shift = Shift::query()->findOrFail($data['shift_id']);
        abort_unless(app(HrmsAccessScope::class)->allows($request->user(), $shift->company_id), 403);
        $count = $this->service->assignMany($request->user(), $shift, $data['department_id'] ?? null, $data['employee_ids'] ?? null, $data['effective_from'], $data['effective_to'] ?? null);

        return response()->json(['message' => "Shift assigned to {$count} employee(s).", 'assigned' => $count]);
    }

    public function destroy(Request $request, EmployeeShift $assignment): JsonResponse
    {
        $this->authorize('delete', $assignment);
        $this->service->delete($assignment, $request->user());

        return response()->json(['message' => 'Assignment deleted.']);
    }
}
