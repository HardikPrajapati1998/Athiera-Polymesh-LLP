<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ReviewDecisionRequest;
use App\Modules\HRMS\Http\Requests\ReviewSaveRequest;
use App\Modules\HRMS\Http\Resources\ReviewResource;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Services\ReviewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReviewController extends Controller
{
    public function __construct(private ReviewService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Review::class);

        return ReviewResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function show(Review $review): ReviewResource
    {
        $this->authorize('view', $review);

        return ReviewResource::make($this->service->show($review));
    }

    public function saveSelf(ReviewSaveRequest $request, Review $review): ReviewResource
    {
        $this->authorize('self', $review);

        return ReviewResource::make($this->service->saveSelf($review, $request->user(), $request->validated(), $request->boolean('submit')));
    }

    public function saveManager(ReviewSaveRequest $request, Review $review): ReviewResource
    {
        $this->authorize('manage', $review);

        return ReviewResource::make($this->service->saveManager($review, $request->user(), $request->validated(), $request->boolean('submit')));
    }

    public function approve(ReviewDecisionRequest $request, Review $review): ReviewResource
    {
        $this->authorize('decide', $review);

        return ReviewResource::make($this->service->decide($review, 'approve', $request->user(), $request->validated('note'), $request->validated('final_rating')));
    }

    public function return(ReviewDecisionRequest $request, Review $review): ReviewResource
    {
        $this->authorize('decide', $review);

        return ReviewResource::make($this->service->decide($review, 'return', $request->user(), $request->validated('note')));
    }
}
