<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\OnboardingTaskRequest;
use App\Modules\HRMS\Http\Resources\OnboardingResource;
use App\Modules\HRMS\Models\Onboarding;
use App\Modules\HRMS\Models\OnboardingTask;
use App\Modules\HRMS\Services\OnboardingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OnboardingController extends Controller
{
    public function __construct(private OnboardingService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Onboarding::class);

        return OnboardingResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function show(Onboarding $onboarding): OnboardingResource
    {
        $this->authorize('view', $onboarding);

        return OnboardingResource::make($this->service->show($onboarding));
    }

    public function updateTask(OnboardingTaskRequest $request, OnboardingTask $task): OnboardingResource
    {
        $onboarding = $task->onboarding;
        $this->authorize('update', $onboarding);

        return OnboardingResource::make($this->service->updateTask($task, $request->validated(), $request->user()));
    }
}
