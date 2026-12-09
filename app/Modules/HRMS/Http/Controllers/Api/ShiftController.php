<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ShiftRequest;
use App\Modules\HRMS\Http\Resources\ShiftResource;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftController extends Controller
{
    public function __construct(private ShiftService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Shift::class);

        return ShiftResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(ShiftRequest $request): JsonResponse
    {
        return ShiftResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(Shift $shift): ShiftResource
    {
        $this->authorize('view', $shift);

        return ShiftResource::make($this->service->show($shift));
    }

    public function update(ShiftRequest $request, Shift $shift): ShiftResource
    {
        return ShiftResource::make($this->service->update($shift, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Shift $shift): JsonResponse
    {
        $this->authorize('delete', $shift);
        $this->service->delete($shift, $request->user());

        return response()->json(['message' => 'Shift deleted.']);
    }
}
