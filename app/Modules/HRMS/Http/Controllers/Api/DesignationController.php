<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DesignationRequest;
use App\Modules\HRMS\Http\Resources\DesignationResource;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Services\DesignationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DesignationController extends Controller
{
    public function __construct(private DesignationService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Designation::class);

        return DesignationResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(DesignationRequest $request): JsonResponse
    {
        return DesignationResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Designation $designation): DesignationResource
    {
        $this->authorize('view', $designation);

        return DesignationResource::make($this->service->show($designation));
    }

    public function update(DesignationRequest $request, Designation $designation): DesignationResource
    {
        return DesignationResource::make($this->service->update($designation, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Designation $designation): JsonResponse
    {
        $this->authorize('delete', $designation);
        $this->service->delete($designation, $request->user());

        return response()->json(['message' => 'Designation deleted.']);
    }
}
