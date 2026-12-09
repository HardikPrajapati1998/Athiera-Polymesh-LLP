<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ReviewCycleRequest;
use App\Modules\HRMS\Http\Resources\ReviewCycleResource;
use App\Modules\HRMS\Models\ReviewCycle;
use App\Modules\HRMS\Services\ReviewCycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReviewCycleController extends Controller
{
    public function __construct(private ReviewCycleService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ReviewCycle::class);

        return ReviewCycleResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(ReviewCycleRequest $request): JsonResponse
    {
        return ReviewCycleResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(ReviewCycle $reviewCycle): ReviewCycleResource
    {
        $this->authorize('view', $reviewCycle);

        return ReviewCycleResource::make($this->service->show($reviewCycle));
    }

    public function update(ReviewCycleRequest $request, ReviewCycle $reviewCycle): ReviewCycleResource
    {
        return ReviewCycleResource::make($this->service->update($reviewCycle, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, ReviewCycle $reviewCycle): JsonResponse
    {
        $this->authorize('delete', $reviewCycle);
        $this->service->delete($reviewCycle, $request->user());

        return response()->json(['message' => 'Cycle deleted.']);
    }

    public function launch(Request $request, ReviewCycle $reviewCycle): ReviewCycleResource
    {
        $this->authorize('launch', $reviewCycle);

        return ReviewCycleResource::make($this->service->launch($reviewCycle, $request->user()));
    }

    public function close(Request $request, ReviewCycle $reviewCycle): ReviewCycleResource
    {
        $this->authorize('close', $reviewCycle);

        return ReviewCycleResource::make($this->service->close($reviewCycle, $request->user()));
    }
}
