<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Settings\SettingsService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Core\StoreSettingRequest;
use App\Http\Resources\Api\V1\ErpSettingResource;
use App\Models\ErpSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SettingController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ErpSetting::class);

        return ErpSettingResource::collection(ErpSetting::query()
            ->orderBy('key')
            ->paginate(100));
    }

    public function store(StoreSettingRequest $request, SettingsService $settings): JsonResponse
    {
        $setting = $settings->put(
            $request->validated('key'),
            $request->validated('value'),
            $request->validated('value_type'),
            $request->boolean('is_encrypted'),
            $request->boolean('is_public'),
            $request->user(),
        );

        return ErpSettingResource::make($setting)
            ->response()
            ->setStatusCode($setting->wasRecentlyCreated ? 201 : 200);
    }

    public function update(StoreSettingRequest $request, SettingsService $settings): JsonResponse
    {
        return $this->store($request, $settings);
    }
}
