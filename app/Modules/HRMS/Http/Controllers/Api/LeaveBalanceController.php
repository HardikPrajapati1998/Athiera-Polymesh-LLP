<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\LeaveAdjustRequest;
use App\Modules\HRMS\Http\Requests\LeaveAllocateRequest;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\LeaveAllocation;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Services\LeaveBalanceService;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveBalanceController extends Controller
{
    public function __construct(private LeaveBalanceService $service, private EmployeeAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        $this->authorize('viewFor', [LeaveAllocation::class, $employee]);

        return response()->json(['data' => $this->service->balances($employee, (int) $request->query('year', now()->year)), 'employee_id' => $employee->getKey()]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        $this->authorize('viewFor', [LeaveAllocation::class, $employee]);

        return response()->json(['data' => $this->service->transactions($employee, $request->integer('leave_type_id') ?: null, (int) $request->query('year', now()->year))
            ->map(fn ($row): array => ['id' => $row->id, 'leave_type' => $row->leaveType?->only(['id', 'name', 'code']), 'type' => $row->type, 'days' => (float) $row->days, 'note' => $row->note, 'application_id' => $row->application_id, 'created_at' => $row->created_at])]);
    }

    public function allocate(LeaveAllocateRequest $request): JsonResponse
    {
        $this->authorize('manage', LeaveAllocation::class);
        $type = LeaveType::query()->findOrFail($request->validated('leave_type_id'));
        abort_unless(app(HrmsAccessScope::class)->allows($request->user(), $type->company_id), 403);
        $employee = $request->validated('employee_id') ? Employee::query()->findOrFail($request->validated('employee_id')) : null;

        if ($employee !== null) {
            $this->authorize('manageFor', [LeaveAllocation::class, $employee]);
        }

        $count = $this->service->allocate($type, (int) $request->validated('year'), $employee, $request->validated('days') !== null ? (float) $request->validated('days') : null, $request->user());

        return response()->json(['message' => "Leave allocated to {$count} employee(s).", 'allocated' => $count]);
    }

    public function adjust(LeaveAdjustRequest $request): JsonResponse
    {
        $employee = Employee::query()->findOrFail($request->validated('employee_id'));
        $this->authorize('manageFor', [LeaveAllocation::class, $employee]);
        $type = LeaveType::query()->findOrFail($request->validated('leave_type_id'));
        $transaction = $this->service->adjust($employee, $type, (int) $request->validated('year'), $request->validated('kind'), (float) $request->validated('days'), $request->validated('note'), $request->user());

        return response()->json(['message' => 'Leave balance updated.', 'data' => ['id' => $transaction->id, 'days' => (float) $transaction->days]], 201);
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->filled('employee_id') ? Employee::query()->findOrFail($request->query('employee_id')) : $this->access->currentEmployee($request->user());
        abort_if($employee === null, 422, 'Your account is not linked to an employee record.');

        return $employee;
    }
}
