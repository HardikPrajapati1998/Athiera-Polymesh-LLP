<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DocumentCategoryRequest;
use App\Modules\HRMS\Http\Resources\DocumentCategoryResource;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Services\DocumentCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DocumentCategoryController extends Controller
{
    public function __construct(private DocumentCategoryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DocumentCategory::class);

        return DocumentCategoryResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(DocumentCategoryRequest $request): JsonResponse
    {
        return DocumentCategoryResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(DocumentCategory $documentCategory): DocumentCategoryResource
    {
        $this->authorize('view', $documentCategory);

        return DocumentCategoryResource::make($this->service->show($documentCategory));
    }

    public function update(DocumentCategoryRequest $request, DocumentCategory $documentCategory): DocumentCategoryResource
    {
        return DocumentCategoryResource::make($this->service->update($documentCategory, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, DocumentCategory $documentCategory): JsonResponse
    {
        $this->authorize('delete', $documentCategory);
        $this->service->delete($documentCategory, $request->user());

        return response()->json(['message' => 'Document category deleted.']);
    }
}
