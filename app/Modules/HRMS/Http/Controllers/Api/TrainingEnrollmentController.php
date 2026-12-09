<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\TrainingEnrollRequest;
use App\Modules\HRMS\Http\Requests\TrainingFeedbackRequest;
use App\Modules\HRMS\Http\Requests\TrainingOutcomeRequest;
use App\Modules\HRMS\Http\Resources\TrainingEnrollmentResource;
use App\Modules\HRMS\Models\TrainingEnrollment;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Services\TrainingEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TrainingEnrollmentController extends Controller
{
    public function __construct(private TrainingEnrollmentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TrainingEnrollment::class);

        return TrainingEnrollmentResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(TrainingEnrollRequest $request): JsonResponse
    {
        $program = TrainingProgram::query()->findOrFail($request->validated('program_id'));
        $this->authorize('view', $program);

        return TrainingEnrollmentResource::collection($this->service->enroll($request->user(), $program, $request->validated('employee_ids')))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, TrainingEnrollment $enrollment): TrainingEnrollmentResource
    {
        $this->authorize('cancel', $enrollment);

        return TrainingEnrollmentResource::make($this->service->cancel($enrollment, $request->user()));
    }

    public function complete(TrainingOutcomeRequest $request, TrainingEnrollment $enrollment): TrainingEnrollmentResource
    {
        $this->authorize('complete', $enrollment);

        return TrainingEnrollmentResource::make($this->service->complete($request->user(), $enrollment, $request->validated()));
    }

    public function feedback(TrainingFeedbackRequest $request, TrainingEnrollment $enrollment): TrainingEnrollmentResource
    {
        $this->authorize('feedback', $enrollment);

        return TrainingEnrollmentResource::make($this->service->giveFeedback($request->user(), $enrollment, $request->validated()));
    }

    public function certificate(Request $request, TrainingEnrollment $enrollment): Response
    {
        $this->authorize('view', $enrollment);

        return response($this->service->certificatePdf($enrollment, $request->user()), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="certificate-'.$enrollment->getKey().'.pdf"']);
    }
}
