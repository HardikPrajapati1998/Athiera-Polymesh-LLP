<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Services\ShiftCalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftCalendarController extends Controller
{
    public function __invoke(Request $request, ShiftCalendarService $service): JsonResponse
    {
        $this->authorize('viewAny', Shift::class);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json($service->month($request->user(), $request->query()));
    }
}
