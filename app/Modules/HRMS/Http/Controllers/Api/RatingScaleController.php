<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\RatingScaleRequest;
use App\Modules\HRMS\Http\Resources\RatingScaleResource;
use App\Modules\HRMS\Models\RatingScale;
use App\Modules\HRMS\Services\RatingScaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RatingScaleController extends Controller
{
    public function __construct(private RatingScaleService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', RatingScale::class);

        return RatingScaleResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(RatingScaleRequest $request): JsonResponse
    {
        return RatingScaleResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(RatingScale $ratingScale): RatingScaleResource
    {
        $this->authorize('view', $ratingScale);

        return RatingScaleResource::make($this->service->show($ratingScale));
    }

    public function update(RatingScaleRequest $request, RatingScale $ratingScale): RatingScaleResource
    {
        return RatingScaleResource::make($this->service->update($ratingScale, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, RatingScale $ratingScale): JsonResponse
    {
        $this->authorize('delete', $ratingScale);
        $this->service->delete($ratingScale, $request->user());

        return response()->json(['message' => 'Rating scale deleted.']);
    }
}
