<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\AttendanceCorrectionRequest;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Resources\AttendanceCorrectionResource;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Services\AttendanceCorrectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceCorrectionController extends Controller
{
    public function __construct(private AttendanceCorrectionService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AttendanceCorrection::class);

        return AttendanceCorrectionResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(AttendanceCorrectionRequest $request): JsonResponse
    {
        $this->authorize('create', AttendanceCorrection::class);

        return AttendanceCorrectionResource::make($this->service->request($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function approve(DecisionNoteRequest $request, AttendanceCorrection $correction): AttendanceCorrectionResource
    {
        $this->authorize('approve', $correction);

        return AttendanceCorrectionResource::make($this->service->decide($correction, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, AttendanceCorrection $correction): AttendanceCorrectionResource
    {
        $this->authorize('reject', $correction);

        return AttendanceCorrectionResource::make($this->service->decide($correction, 'reject', $request->user(), $request->validated('note')));
    }
}
