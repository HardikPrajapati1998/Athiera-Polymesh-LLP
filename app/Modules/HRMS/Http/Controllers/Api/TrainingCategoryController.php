<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\TrainingCategoryRequest;
use App\Modules\HRMS\Http\Resources\TrainingCategoryResource;
use App\Modules\HRMS\Models\TrainingCategory;
use App\Modules\HRMS\Services\TrainingCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TrainingCategoryController extends Controller
{
    public function __construct(private TrainingCategoryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TrainingCategory::class);

        return TrainingCategoryResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(TrainingCategoryRequest $request): JsonResponse
    {
        return TrainingCategoryResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(TrainingCategory $trainingCategory): TrainingCategoryResource
    {
        $this->authorize('view', $trainingCategory);

        return TrainingCategoryResource::make($this->service->show($trainingCategory));
    }

    public function update(TrainingCategoryRequest $request, TrainingCategory $trainingCategory): TrainingCategoryResource
    {
        return TrainingCategoryResource::make($this->service->update($trainingCategory, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, TrainingCategory $trainingCategory): JsonResponse
    {
        $this->authorize('delete', $trainingCategory);
        $this->service->delete($trainingCategory, $request->user());

        return response()->json(['message' => 'Training category deleted.']);
    }
}
