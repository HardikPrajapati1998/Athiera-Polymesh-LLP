<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\TrainingAttendanceRequest;
use App\Modules\HRMS\Http\Requests\TrainingProgramRequest;
use App\Modules\HRMS\Http\Resources\TrainingProgramResource;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Services\TrainingEnrollmentService;
use App\Modules\HRMS\Services\TrainingProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class TrainingProgramController extends Controller
{
    public function __construct(private TrainingProgramService $service, private TrainingEnrollmentService $enrollments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TrainingProgram::class);

        return TrainingProgramResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function calendar(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TrainingProgram::class);
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($data['from'] ?? now()->startOfMonth());
        $to = Carbon::parse($data['to'] ?? $from->copy()->endOfMonth());

        return TrainingProgramResource::collection($this->service->calendar($request->user(), $from, $to));
    }

    public function store(TrainingProgramRequest $request): JsonResponse
    {
        return TrainingProgramResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(TrainingProgram $trainingProgram): TrainingProgramResource
    {
        $this->authorize('view', $trainingProgram);

        return TrainingProgramResource::make($this->service->show($trainingProgram));
    }

    public function update(TrainingProgramRequest $request, TrainingProgram $trainingProgram): TrainingProgramResource
    {
        return TrainingProgramResource::make($this->service->update($trainingProgram, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, TrainingProgram $trainingProgram): JsonResponse
    {
        $this->authorize('delete', $trainingProgram);
        $this->service->delete($trainingProgram, $request->user());

        return response()->json(['message' => 'Program deleted.']);
    }

    public function publish(Request $request, TrainingProgram $trainingProgram): TrainingProgramResource
    {
        $this->authorize('publish', $trainingProgram);

        return TrainingProgramResource::make($this->service->publish($trainingProgram, $request->user()));
    }

    public function complete(Request $request, TrainingProgram $trainingProgram): TrainingProgramResource
    {
        $this->authorize('close', $trainingProgram);

        return TrainingProgramResource::make($this->service->complete($trainingProgram, $request->user()));
    }

    public function cancel(Request $request, TrainingProgram $trainingProgram): TrainingProgramResource
    {
        $this->authorize('close', $trainingProgram);

        return TrainingProgramResource::make($this->service->cancel($trainingProgram, $request->user()));
    }

    public function attendance(Request $request, TrainingProgram $trainingProgram): JsonResponse
    {
        $this->authorize('manage', $trainingProgram);
        $data = $request->validate(['date' => ['required', 'date']]);

        return response()->json(['data' => $this->enrollments->sheet($trainingProgram, Carbon::parse($data['date']))]);
    }

    public function markAttendance(TrainingAttendanceRequest $request, TrainingProgram $trainingProgram): JsonResponse
    {
        $this->authorize('manage', $trainingProgram);
        $this->enrollments->markAttendance($request->user(), $trainingProgram, Carbon::parse($request->validated('date')), $request->validated('records'));

        return response()->json(['message' => 'Attendance saved.']);
    }

    public function feedback(Request $request, TrainingProgram $trainingProgram): JsonResponse
    {
        $this->authorize('manage', $trainingProgram);

        return response()->json(['data' => $this->enrollments->feedbackSummary($trainingProgram)]);
    }
}
