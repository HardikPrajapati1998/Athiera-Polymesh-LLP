<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\GoalProgressRequest;
use App\Modules\HRMS\Http\Requests\GoalRequest;
use App\Modules\HRMS\Http\Resources\GoalResource;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Services\GoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GoalController extends Controller
{
    public function __construct(private GoalService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Goal::class);

        return GoalResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(GoalRequest $request): JsonResponse
    {
        $this->authorize('create', Goal::class);

        return GoalResource::make($this->service->create($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function update(GoalRequest $request, Goal $goal): GoalResource
    {
        $this->authorize('update', $goal);

        return GoalResource::make($this->service->update($goal, $request->user(), $request->safe()->except('employee_id')));
    }

    public function destroy(Request $request, Goal $goal): JsonResponse
    {
        $this->authorize('delete', $goal);
        $this->service->delete($goal, $request->user());

        return response()->json(['message' => 'Goal deleted.']);
    }

    public function progress(GoalProgressRequest $request, Goal $goal): GoalResource
    {
        $this->authorize('update', $goal);

        return GoalResource::make($this->service->updateProgress($goal, $request->user(), $request->validated('progress')));
    }

    public function approve(DecisionNoteRequest $request, Goal $goal): GoalResource
    {
        $this->authorize('decide', $goal);

        return GoalResource::make($this->service->decide($goal, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, Goal $goal): GoalResource
    {
        $this->authorize('decide', $goal);

        return GoalResource::make($this->service->decide($goal, 'reject', $request->user(), $request->validated('note')));
    }
}
