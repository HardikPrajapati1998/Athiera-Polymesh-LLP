<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ExpenseCategoryRequest;
use App\Modules\HRMS\Http\Resources\ExpenseCategoryResource;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Services\ExpenseCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExpenseCategoryController extends Controller
{
    public function __construct(private ExpenseCategoryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ExpenseCategory::class);

        return ExpenseCategoryResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(ExpenseCategoryRequest $request): JsonResponse
    {
        return ExpenseCategoryResource::make($this->service->create($request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function show(ExpenseCategory $expenseCategory): ExpenseCategoryResource
    {
        $this->authorize('view', $expenseCategory);

        return ExpenseCategoryResource::make($this->service->show($expenseCategory));
    }

    public function update(ExpenseCategoryRequest $request, ExpenseCategory $expenseCategory): ExpenseCategoryResource
    {
        return ExpenseCategoryResource::make($this->service->update($expenseCategory, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, ExpenseCategory $expenseCategory): JsonResponse
    {
        $this->authorize('delete', $expenseCategory);
        $this->service->delete($expenseCategory, $request->user());

        return response()->json(['message' => 'Category deleted.']);
    }
}
