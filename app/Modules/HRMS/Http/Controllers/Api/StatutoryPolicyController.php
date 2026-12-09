<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\StatutoryPolicyRequest;
use App\Modules\HRMS\Http\Resources\StatutoryPolicyResource;
use App\Modules\HRMS\Models\StatutoryPolicy;
use App\Modules\HRMS\Services\StatutoryPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StatutoryPolicyController extends Controller
{
    public function __construct(private StatutoryPolicyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', StatutoryPolicy::class);

        return StatutoryPolicyResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(StatutoryPolicyRequest $request): JsonResponse
    {
        return StatutoryPolicyResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(StatutoryPolicy $statutoryPolicy): StatutoryPolicyResource
    {
        $this->authorize('view', $statutoryPolicy);

        return StatutoryPolicyResource::make($this->service->show($statutoryPolicy));
    }

    public function update(StatutoryPolicyRequest $request, StatutoryPolicy $statutoryPolicy): StatutoryPolicyResource
    {
        return StatutoryPolicyResource::make($this->service->update($statutoryPolicy, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, StatutoryPolicy $statutoryPolicy): JsonResponse
    {
        $this->authorize('delete', $statutoryPolicy);
        $this->service->delete($statutoryPolicy, $request->user());

        return response()->json(['message' => 'Rule deleted.']);
    }
}
