<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\DocumentRenewRequest;
use App\Modules\HRMS\Http\Requests\RequiredNoteRequest;
use App\Modules\HRMS\Http\Resources\EmployeeDocumentResource;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Services\EmployeeDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DocumentController extends Controller
{
    public function __construct(private EmployeeDocumentService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EmployeeDocument::class);

        return EmployeeDocumentResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function history(EmployeeDocument $employeeDocument): AnonymousResourceCollection
    {
        $this->authorize('view', $employeeDocument);

        return EmployeeDocumentResource::collection($this->service->history($employeeDocument));
    }

    public function verify(DecisionNoteRequest $request, EmployeeDocument $employeeDocument): EmployeeDocumentResource
    {
        $this->authorize('verify', $employeeDocument);

        return EmployeeDocumentResource::make($this->service->verify($request->user(), $employeeDocument, $request->validated('note')));
    }

    public function reject(RequiredNoteRequest $request, EmployeeDocument $employeeDocument): EmployeeDocumentResource
    {
        $this->authorize('verify', $employeeDocument);

        return EmployeeDocumentResource::make($this->service->reject($request->user(), $employeeDocument, $request->validated('note')));
    }

    public function renew(DocumentRenewRequest $request, EmployeeDocument $employeeDocument): JsonResponse
    {
        $this->authorize('renew', $employeeDocument);

        return EmployeeDocumentResource::make($this->service->renew($request->user(), $employeeDocument, $request->file('file'), $request->safe()->except('file')))->response()->setStatusCode(201);
    }
}
