<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\RequisitionRequest;
use App\Modules\HRMS\Http\Resources\JobRequisitionResource;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Services\RequisitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RequisitionController extends Controller
{
    public function __construct(private RequisitionService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', JobRequisition::class);

        return JobRequisitionResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(RequisitionRequest $request): JsonResponse
    {
        return JobRequisitionResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(JobRequisition $requisition): JobRequisitionResource
    {
        $this->authorize('view', $requisition);

        return JobRequisitionResource::make($this->service->show($requisition));
    }

    public function update(RequisitionRequest $request, JobRequisition $requisition): JobRequisitionResource
    {
        return JobRequisitionResource::make($this->service->update($requisition, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, JobRequisition $requisition): JsonResponse
    {
        $this->authorize('delete', $requisition);
        $this->service->delete($requisition, $request->user());

        return response()->json(['message' => 'Requisition deleted.']);
    }

    public function submit(Request $request, JobRequisition $requisition): JobRequisitionResource
    {
        $this->authorize('update', $requisition);

        return JobRequisitionResource::make($this->service->transition($requisition, 'submit', $request->user()));
    }

    public function approve(DecisionNoteRequest $request, JobRequisition $requisition): JobRequisitionResource
    {
        $this->authorize('approve', $requisition);

        return JobRequisitionResource::make($this->service->transition($requisition, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, JobRequisition $requisition): JobRequisitionResource
    {
        $this->authorize('reject', $requisition);

        return JobRequisitionResource::make($this->service->transition($requisition, 'reject', $request->user(), $request->validated('note')));
    }

    public function close(DecisionNoteRequest $request, JobRequisition $requisition): JobRequisitionResource
    {
        $this->authorize('update', $requisition);

        return JobRequisitionResource::make($this->service->transition($requisition, 'close', $request->user(), $request->validated('note')));
    }
}
