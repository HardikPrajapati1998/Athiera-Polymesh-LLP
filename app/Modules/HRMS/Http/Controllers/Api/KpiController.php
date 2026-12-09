<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\KpiRequest;
use App\Modules\HRMS\Http\Resources\KpiResource;
use App\Modules\HRMS\Models\Kpi;
use App\Modules\HRMS\Services\KpiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KpiController extends Controller
{
    public function __construct(private KpiService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Kpi::class);

        return KpiResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(KpiRequest $request): JsonResponse
    {
        return KpiResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(Kpi $kpi): KpiResource
    {
        $this->authorize('view', $kpi);

        return KpiResource::make($this->service->show($kpi));
    }

    public function update(KpiRequest $request, Kpi $kpi): KpiResource
    {
        return KpiResource::make($this->service->update($kpi, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Kpi $kpi): JsonResponse
    {
        $this->authorize('delete', $kpi);
        $this->service->delete($kpi, $request->user());

        return response()->json(['message' => 'KPI deleted.']);
    }
}
