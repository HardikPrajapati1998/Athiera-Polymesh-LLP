<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $service) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.dashboard.view'), 403);

        return response()->json(['data' => $this->service->summary($request->user())]);
    }
}
