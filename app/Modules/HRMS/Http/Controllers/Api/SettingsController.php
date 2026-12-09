<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\SequenceRequest;
use App\Modules\HRMS\Http\Requests\SettingsRequest;
use App\Modules\HRMS\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private SettingsService $service) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.settings.view'), 403);

        return response()->json(['data' => $this->service->all()]);
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $this->service->update($request->user(), $request->validated('values', []), $request->validated('templates', []));

        return response()->json(['data' => $this->service->all()]);
    }

    public function updateSequence(SequenceRequest $request, string $key): JsonResponse
    {
        $this->service->updateSequence($request->user(), $key, $request->validated());

        return response()->json(['data' => $this->service->all()]);
    }
}
