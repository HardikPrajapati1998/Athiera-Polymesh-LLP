<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\FeedbackRequest;
use App\Modules\HRMS\Http\Requests\ImprovementPlanCloseRequest;
use App\Modules\HRMS\Http\Requests\ImprovementPlanRequest;
use App\Modules\HRMS\Http\Resources\FeedbackResource;
use App\Modules\HRMS\Http\Resources\ImprovementPlanResource;
use App\Modules\HRMS\Models\Feedback;
use App\Modules\HRMS\Models\ImprovementPlan;
use App\Modules\HRMS\Services\FeedbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FeedbackController extends Controller
{
    public function __construct(private FeedbackService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Feedback::class);

        return FeedbackResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(FeedbackRequest $request): JsonResponse
    {
        $this->authorize('create', Feedback::class);

        return FeedbackResource::make($this->service->give($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function plans(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ImprovementPlan::class);

        return ImprovementPlanResource::collection($this->service->plans($request->user(), $request->query()));
    }

    public function storePlan(ImprovementPlanRequest $request): JsonResponse
    {
        $this->authorize('create', ImprovementPlan::class);

        return ImprovementPlanResource::make($this->service->createPlan($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function closePlan(ImprovementPlanCloseRequest $request, ImprovementPlan $plan): ImprovementPlanResource
    {
        $this->authorize('update', $plan);
        $data = $request->validated();

        return ImprovementPlanResource::make($this->service->closePlan($plan, $request->user(), $data['outcome'], $data['note'], $data['end_date'] ?? null));
    }
}
