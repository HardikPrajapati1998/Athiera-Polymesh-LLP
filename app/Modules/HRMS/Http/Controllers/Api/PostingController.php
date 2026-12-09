<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\PostingRequest;
use App\Modules\HRMS\Http\Resources\JobPostingResource;
use App\Modules\HRMS\Models\JobPosting;
use App\Modules\HRMS\Services\PostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PostingController extends Controller
{
    public function __construct(private PostingService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', JobPosting::class);

        return JobPostingResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(PostingRequest $request): JsonResponse
    {
        return JobPostingResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(JobPosting $posting): JobPostingResource
    {
        $this->authorize('view', $posting);

        return JobPostingResource::make($this->service->show($posting));
    }

    public function update(PostingRequest $request, JobPosting $posting): JobPostingResource
    {
        return JobPostingResource::make($this->service->update($posting, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, JobPosting $posting): JsonResponse
    {
        $this->authorize('delete', $posting);
        $this->service->delete($posting, $request->user());

        return response()->json(['message' => 'Posting deleted.']);
    }

    public function publish(Request $request, JobPosting $posting): JobPostingResource
    {
        $this->authorize('update', $posting);

        return JobPostingResource::make($this->service->publish($posting, $request->user()));
    }

    public function close(Request $request, JobPosting $posting): JobPostingResource
    {
        $this->authorize('update', $posting);

        return JobPostingResource::make($this->service->close($posting, $request->user()));
    }
}
