<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\CandidateRequest;
use App\Modules\HRMS\Http\Requests\CandidateResumeRequest;
use App\Modules\HRMS\Http\Requests\CandidateStatusRequest;
use App\Modules\HRMS\Http\Requests\ConvertCandidateRequest;
use App\Modules\HRMS\Http\Resources\CandidateResource;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Services\CandidateConversionService;
use App\Modules\HRMS\Services\CandidateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CandidateController extends Controller
{
    public function __construct(private CandidateService $service, private CandidateConversionService $conversion) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Candidate::class);

        return CandidateResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Candidate::class);

        return $this->service->export($request->user(), $request->query());
    }

    public function store(CandidateRequest $request): JsonResponse
    {
        return CandidateResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(Candidate $candidate): CandidateResource
    {
        $this->authorize('view', $candidate);

        return CandidateResource::make($this->service->show($candidate));
    }

    public function update(CandidateRequest $request, Candidate $candidate): CandidateResource
    {
        return CandidateResource::make($this->service->update($candidate, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Candidate $candidate): JsonResponse
    {
        $this->authorize('delete', $candidate);
        $this->service->delete($candidate, $request->user());

        return response()->json(['message' => 'Candidate deleted.']);
    }

    public function status(CandidateStatusRequest $request, Candidate $candidate): CandidateResource
    {
        $this->authorize('update', $candidate);

        return CandidateResource::make($this->service->changeStatus($candidate, $request->validated('status'), $request->user(), $request->validated('note')));
    }

    public function history(Candidate $candidate): JsonResponse
    {
        $this->authorize('view', $candidate);

        return response()->json(['data' => $this->service->history($candidate)->map(fn ($row): array => $row->only(['id', 'from_status', 'to_status', 'note', 'changed_by', 'created_at']))]);
    }

    public function storeResume(CandidateResumeRequest $request, Candidate $candidate): CandidateResource
    {
        $this->authorize('update', $candidate);

        return CandidateResource::make($this->service->storeResume($candidate, $request->file('file'), $request->user()));
    }

    public function resume(Candidate $candidate): StreamedResponse
    {
        $this->authorize('view', $candidate);
        $file = $this->service->resume($candidate);
        abort_unless($file !== null && Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function convert(ConvertCandidateRequest $request, Candidate $candidate): JsonResponse
    {
        $this->authorize('convert', $candidate);
        $result = $this->conversion->convert($candidate, $request->validated(), $request->user());

        return response()->json([
            'data' => CandidateResource::make($result['candidate']),
            'employee' => ['id' => $result['employee']->getKey(), 'employee_code' => $result['employee']->employee_code],
        ], 201);
    }
}
