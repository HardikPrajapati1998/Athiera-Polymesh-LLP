<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\LeaveApplicationRequest;
use App\Modules\HRMS\Http\Requests\LeaveAttachmentRequest;
use App\Modules\HRMS\Http\Resources\LeaveApplicationResource;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveAttachment;
use App\Modules\HRMS\Services\LeaveApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveApplicationController extends Controller
{
    public function __construct(private LeaveApplicationService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LeaveApplication::class);

        return LeaveApplicationResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function calendar(Request $request): JsonResponse
    {
        $this->authorize('viewAny', LeaveApplication::class);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return response()->json(['data' => $this->service->calendar($request->user(), $request->query('month', now()->format('Y-m')))]);
    }

    public function store(LeaveApplicationRequest $request): JsonResponse
    {
        $this->authorize('create', LeaveApplication::class);

        return LeaveApplicationResource::make($this->service->apply($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function show(LeaveApplication $application): LeaveApplicationResource
    {
        $this->authorize('view', $application);

        return LeaveApplicationResource::make($this->service->show($application));
    }

    public function approve(DecisionNoteRequest $request, LeaveApplication $application): LeaveApplicationResource
    {
        $this->authorize('approve', $application);

        return LeaveApplicationResource::make($this->service->decide($application, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, LeaveApplication $application): LeaveApplicationResource
    {
        $this->authorize('reject', $application);

        return LeaveApplicationResource::make($this->service->decide($application, 'reject', $request->user(), $request->validated('note')));
    }

    public function addAttachment(LeaveAttachmentRequest $request, LeaveApplication $application): LeaveApplicationResource
    {
        $this->authorize('attach', $application);

        return LeaveApplicationResource::make($this->service->addAttachment($application, $request->file('file'), $request->user()));
    }

    public function removeAttachment(Request $request, LeaveApplication $application, LeaveAttachment $attachment): LeaveApplicationResource
    {
        $this->authorize('attach', $application);

        return LeaveApplicationResource::make($this->service->removeAttachment($application, $attachment, $request->user()));
    }

    public function attachment(LeaveApplication $application, LeaveAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->application_id === $application->getKey(), 404);
        $this->authorize('view', $application);
        $file = $attachment->document;
        abort_unless($file !== null && Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(DecisionNoteRequest $request, LeaveApplication $application): LeaveApplicationResource
    {
        $this->authorize('cancel', $application);

        return LeaveApplicationResource::make($this->service->cancel($application, $request->user(), $request->validated('note')));
    }
}
