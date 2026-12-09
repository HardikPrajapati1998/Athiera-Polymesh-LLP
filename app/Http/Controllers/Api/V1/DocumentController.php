<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Files\DocumentService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Core\StoreDocumentRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Document::class);

        return DocumentResource::collection(Document::query()
            ->when(
                ! $request->user()->hasPermissionTo('core.documents.view-all'),
                fn ($query) => $query->where('uploaded_by', $request->user()->getKey()),
            )
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }

    public function store(StoreDocumentRequest $request, DocumentService $documents): JsonResponse
    {
        $document = $documents->store($request->file('file'), $request->user());

        return DocumentResource::make($document)->response()->setStatusCode(201);
    }

    public function show(Document $document): DocumentResource
    {
        $this->authorize('view', $document);

        return DocumentResource::make($document->load('uploader:id,name'));
    }

    public function download(Document $document): StreamedResponse
    {
        $this->authorize('view', $document);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name);
    }

    public function destroy(Request $request, Document $document, DocumentService $documents): JsonResponse
    {
        $this->authorize('delete', $document);
        $documents->delete($document, $request->user());

        return response()->json([], 204);
    }
}
