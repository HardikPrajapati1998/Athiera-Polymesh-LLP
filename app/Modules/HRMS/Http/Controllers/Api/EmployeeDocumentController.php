<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\EmployeeDocumentRequest;
use App\Modules\HRMS\Http\Resources\EmployeeDocumentResource;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Services\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    public function __construct(private EmployeeService $service) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        $this->authorize('viewDocuments', $employee);

        return EmployeeDocumentResource::collection($employee->documents()->with('document')->latest()->get());
    }

    public function store(EmployeeDocumentRequest $request, Employee $employee): JsonResponse
    {
        $record = $this->service->storeDocument($employee, $request->file('file'), $request->safe()->except('file'), $request->user());

        return EmployeeDocumentResource::make($record)->response()->setStatusCode(201);
    }

    public function download(Employee $employee, EmployeeDocument $document): StreamedResponse
    {
        abort_unless($document->employee_id === $employee->getKey(), 404);
        $this->authorize('downloadDocuments', $employee);
        $file = $document->document;
        abort_unless($file !== null && Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Request $request, Employee $employee, EmployeeDocument $document): JsonResponse
    {
        abort_unless($document->employee_id === $employee->getKey(), 404);
        $this->authorize('manageDocuments', $employee);
        $this->service->deleteDocument($document, $request->user());

        return response()->json(['message' => 'Document deleted.']);
    }
}
