<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\BranchRequest;
use App\Modules\HRMS\Http\Resources\BranchResource;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Services\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BranchController extends Controller
{
    public function __construct(private BranchService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Branch::class);

        return BranchResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(BranchRequest $request): JsonResponse
    {
        return BranchResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Branch $branch): BranchResource
    {
        $this->authorize('view', $branch);

        return BranchResource::make($this->service->show($branch));
    }

    public function update(BranchRequest $request, Branch $branch): BranchResource
    {
        return BranchResource::make($this->service->update($branch, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize('delete', $branch);
        $this->service->delete($branch, $request->user());

        return response()->json(['message' => 'Branch deleted.']);
    }
}
