<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Enums\EmployeeStatus;
use App\Modules\HRMS\Http\Requests\EmployeePhotoRequest;
use App\Modules\HRMS\Http\Requests\EmployeeRequest;
use App\Modules\HRMS\Http\Resources\EmployeeResource;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Services\EmployeeExporter;
use App\Modules\HRMS\Services\EmployeeService;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(private EmployeeService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Employee::class);

        return EmployeeResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(EmployeeRequest $request): JsonResponse
    {
        return EmployeeResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Employee $employee): EmployeeResource
    {
        $this->authorize('view', $employee);

        return EmployeeResource::make($this->service->show($employee));
    }

    public function update(EmployeeRequest $request, Employee $employee): EmployeeResource
    {
        return EmployeeResource::make($this->service->update($employee, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('delete', $employee);
        $this->service->delete($employee, $request->user());

        return response()->json(['message' => 'Employee deleted.']);
    }

    /** The signed-in user's own employee record. */
    public function me(Request $request, EmployeeAccess $access): EmployeeResource
    {
        abort_unless($request->user()->hasPermissionTo('hrms.profile.view'), 403);
        $employee = $access->currentEmployee($request->user());
        abort_if($employee === null, 404, 'No employee record is linked to your account.');

        return EmployeeResource::make($this->service->show($employee));
    }

    public function hierarchy(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Employee::class);

        return response()->json(['data' => $this->service->hierarchy($request->user())]);
    }

    public function export(Request $request, EmployeeExporter $exporter): StreamedResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.employees.export') && $request->user()->hasPermissionTo('hrms.employees.view'), 403);
        $format = $request->validate(['format' => ['nullable', Rule::in(['xlsx', 'csv'])]])['format'] ?? 'xlsx';

        return $exporter->download($request->user(), $request->query(), $format);
    }

    public function bulk(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.employees.bulk-action') && $request->user()->hasPermissionTo('hrms.employees.update'), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $count = $this->service->bulkStatus($data['ids'], $data['action'] === 'activate' ? EmployeeStatus::Active->value : EmployeeStatus::Inactive->value, $request->user());

        return response()->json(['message' => "{$count} employee(s) updated.", 'updated' => $count]);
    }

    public function createLogin(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('createLogin', $employee);

        return response()->json(['data' => $this->service->createLogin($employee, $request->user())], 201);
    }

    public function storePhoto(EmployeePhotoRequest $request, Employee $employee): EmployeeResource
    {
        return EmployeeResource::make($this->service->show($this->service->storePhoto($employee, $request->file('photo'), $request->user())));
    }

    public function photo(Employee $employee): StreamedResponse
    {
        $this->authorize('view', $employee);
        abort_if($employee->photo_path === null || ! Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function history(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('update', $employee);

        return response()->json(['data' => $employee->history()->get()->map(fn ($row): array => [
            'id' => $row->id,
            'change_type' => $row->change_type,
            'effective_date' => $row->effective_date->toDateString(),
            'old_values' => $row->old_values,
            'new_values' => $row->new_values,
            'reason' => $row->reason,
            'created_at' => $row->created_at,
        ])]);
    }
}
