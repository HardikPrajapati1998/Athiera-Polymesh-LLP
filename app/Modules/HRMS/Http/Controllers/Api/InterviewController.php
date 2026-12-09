<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\InterviewFeedbackRequest;
use App\Modules\HRMS\Http\Requests\InterviewRequest;
use App\Modules\HRMS\Http\Resources\InterviewResource;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateInterview;
use App\Modules\HRMS\Services\InterviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InterviewController extends Controller
{
    public function __construct(private InterviewService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CandidateInterview::class);

        return InterviewResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(InterviewRequest $request, Candidate $candidate): JsonResponse
    {
        $this->authorize('create', CandidateInterview::class);
        $this->authorize('view', $candidate);

        return InterviewResource::make($this->service->schedule($candidate, $request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function update(InterviewRequest $request, CandidateInterview $interview): InterviewResource
    {
        $this->authorize('update', $interview);

        return InterviewResource::make($this->service->update($interview, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, CandidateInterview $interview): JsonResponse
    {
        $this->authorize('update', $interview);
        $this->service->cancel($interview, $request->user());

        return response()->json(['message' => 'Interview cancelled.']);
    }

    public function feedback(InterviewFeedbackRequest $request, CandidateInterview $interview): InterviewResource
    {
        $this->authorize('feedback', $interview);

        return InterviewResource::make($this->service->recordFeedback($interview, $request->validated(), $request->user()));
    }
}
