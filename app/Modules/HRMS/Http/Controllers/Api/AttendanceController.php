<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\AttendanceUpdateRequest;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\ManualAttendanceRequest;
use App\Modules\HRMS\Http\Resources\AttendanceResource;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Services\AttendanceService;
use App\Modules\HRMS\Services\AttendanceSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $service, private AttendanceSummaryService $summary) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Attendance::class);

        return AttendanceResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Attendance::class);

        return $this->service->export($request->user(), $request->query());
    }

    public function today(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Attendance::class);
        $state = $this->service->today($request->user());

        return response()->json(['data' => [
            'linked' => $state['employee'] !== null,
            'employee_id' => $state['employee']?->getKey(),
            'record' => $state['record'] ? AttendanceResource::make($state['record']) : null,
            'shift' => $state['shift']?->only(['id', 'name', 'code', 'start_time', 'end_time']),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $this->authorize('create', Attendance::class);

        return AttendanceResource::make($this->service->checkIn($request->user(), $request->ip()))->response()->setStatusCode(201);
    }

    public function checkOut(Request $request): AttendanceResource
    {
        $this->authorize('create', Attendance::class);

        return AttendanceResource::make($this->service->checkOut($request->user()));
    }

    public function summary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Attendance::class);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json($this->summary->month($request->user(), $request->query()));
    }

    public function store(ManualAttendanceRequest $request): JsonResponse
    {
        $this->authorize('create', Attendance::class);

        return AttendanceResource::make($this->service->manualEntry($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function update(AttendanceUpdateRequest $request, Attendance $attendance): AttendanceResource
    {
        $this->authorize('update', $attendance);

        return AttendanceResource::make($this->service->update($attendance, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Attendance $attendance): JsonResponse
    {
        $this->authorize('delete', $attendance);
        $this->service->delete($attendance, $request->user());

        return response()->json(['message' => 'Attendance deleted.']);
    }

    public function approve(DecisionNoteRequest $request, Attendance $attendance): AttendanceResource
    {
        $this->authorize('approve', $attendance);

        return AttendanceResource::make($this->service->decide($attendance, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, Attendance $attendance): AttendanceResource
    {
        $this->authorize('reject', $attendance);

        return AttendanceResource::make($this->service->decide($attendance, 'reject', $request->user(), $request->validated('note')));
    }

    public function logs(Attendance $attendance): JsonResponse
    {
        $this->authorize('view', $attendance);

        return response()->json(['data' => $this->service->logs($attendance)->map(fn ($log): array => $log->only(['id', 'action', 'old_values', 'new_values', 'note', 'actor_id', 'created_at']))]);
    }
}
