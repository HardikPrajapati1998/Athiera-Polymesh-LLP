<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\TrainerRequest;
use App\Modules\HRMS\Http\Resources\TrainerResource;
use App\Modules\HRMS\Models\Trainer;
use App\Modules\HRMS\Services\TrainerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TrainerController extends Controller
{
    public function __construct(private TrainerService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Trainer::class);

        return TrainerResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(TrainerRequest $request): JsonResponse
    {
        return TrainerResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(Trainer $trainer): TrainerResource
    {
        $this->authorize('view', $trainer);

        return TrainerResource::make($this->service->show($trainer));
    }

    public function update(TrainerRequest $request, Trainer $trainer): TrainerResource
    {
        return TrainerResource::make($this->service->update($trainer, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Trainer $trainer): JsonResponse
    {
        $this->authorize('delete', $trainer);
        $this->service->delete($trainer, $request->user());

        return response()->json(['message' => 'Trainer deleted.']);
    }
}
