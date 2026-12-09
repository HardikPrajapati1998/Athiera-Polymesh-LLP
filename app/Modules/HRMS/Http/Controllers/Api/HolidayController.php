<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\HolidayRequest;
use App\Modules\HRMS\Http\Resources\HolidayResource;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Services\HolidayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HolidayController extends Controller
{
    public function __construct(private HolidayService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Holiday::class);

        return HolidayResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(HolidayRequest $request): JsonResponse
    {
        return HolidayResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(Holiday $holiday): HolidayResource
    {
        $this->authorize('view', $holiday);

        return HolidayResource::make($this->service->show($holiday));
    }

    public function update(HolidayRequest $request, Holiday $holiday): HolidayResource
    {
        return HolidayResource::make($this->service->update($holiday, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Holiday $holiday): JsonResponse
    {
        $this->authorize('delete', $holiday);
        $this->service->delete($holiday, $request->user());

        return response()->json(['message' => 'Holiday deleted.']);
    }
}
