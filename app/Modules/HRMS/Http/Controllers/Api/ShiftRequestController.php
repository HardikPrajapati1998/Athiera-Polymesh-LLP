<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\ShiftChangeRequestRequest;
use App\Modules\HRMS\Http\Resources\ShiftChangeRequestResource;
use App\Modules\HRMS\Models\ShiftChangeRequest;
use App\Modules\HRMS\Services\ShiftRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftRequestController extends Controller
{
    public function __construct(private ShiftRequestService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ShiftChangeRequest::class);

        return ShiftChangeRequestResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(ShiftChangeRequestRequest $request): JsonResponse
    {
        $this->authorize('create', ShiftChangeRequest::class);

        return ShiftChangeRequestResource::make($this->service->request($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function approve(DecisionNoteRequest $request, ShiftChangeRequest $shiftRequest): ShiftChangeRequestResource
    {
        $this->authorize('approve', $shiftRequest);

        return ShiftChangeRequestResource::make($this->service->decide($shiftRequest, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, ShiftChangeRequest $shiftRequest): ShiftChangeRequestResource
    {
        $this->authorize('reject', $shiftRequest);

        return ShiftChangeRequestResource::make($this->service->decide($shiftRequest, 'reject', $request->user(), $request->validated('note')));
    }

    public function cancel(Request $request, ShiftChangeRequest $shiftRequest): ShiftChangeRequestResource
    {
        $this->authorize('cancel', $shiftRequest);

        return ShiftChangeRequestResource::make($this->service->cancel($shiftRequest, $request->user()));
    }
}
