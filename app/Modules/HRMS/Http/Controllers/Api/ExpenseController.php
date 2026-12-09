<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\ExpensePaymentRequest;
use App\Modules\HRMS\Http\Requests\ExpenseReceiptRequest;
use App\Modules\HRMS\Http\Requests\ExpenseRequest;
use App\Modules\HRMS\Http\Resources\ExpenseResource;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\ExpenseReceipt;
use App\Modules\HRMS\Services\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Expense::class);

        return ExpenseResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Expense::class);

        return ExpenseResource::collection($this->service->payments($request->user(), $request->query()));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Expense::class);

        return $this->service->export($request->user(), $request->query());
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        $this->authorize('create', Expense::class);

        return ExpenseResource::make($this->service->create($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function show(Expense $expense): ExpenseResource
    {
        $this->authorize('view', $expense);

        return ExpenseResource::make($this->service->show($expense));
    }

    public function update(ExpenseRequest $request, Expense $expense): ExpenseResource
    {
        return ExpenseResource::make($this->service->update($expense, $request->user(), $request->validated()));
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        $this->authorize('delete', $expense);
        $this->service->delete($expense, $request->user());

        return response()->json(['message' => 'Claim deleted.']);
    }

    public function addReceipt(ExpenseReceiptRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('update', $expense);

        return ExpenseResource::make($this->service->addReceipt($expense, $request->file('file'), $request->user()));
    }

    public function removeReceipt(Request $request, Expense $expense, ExpenseReceipt $receipt): ExpenseResource
    {
        $this->authorize('update', $expense);

        return ExpenseResource::make($this->service->removeReceipt($expense, $receipt, $request->user()));
    }

    public function receipt(Expense $expense, ExpenseReceipt $receipt): StreamedResponse
    {
        abort_unless($receipt->expense_id === $expense->getKey(), 404);
        $this->authorize('view', $expense);
        $file = $receipt->document;
        abort_unless($file !== null && Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function submit(Request $request, Expense $expense): ExpenseResource
    {
        $this->authorize('submit', $expense);

        return ExpenseResource::make($this->service->submit($expense, $request->user()));
    }

    public function approve(DecisionNoteRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('decide', $expense);

        return ExpenseResource::make($this->service->decide($expense, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('decide', $expense);

        return ExpenseResource::make($this->service->decide($expense, 'reject', $request->user(), $request->validated('note')));
    }

    public function cancel(Request $request, Expense $expense): ExpenseResource
    {
        $this->authorize('submit', $expense);

        return ExpenseResource::make($this->service->cancel($expense, $request->user()));
    }

    public function pay(ExpensePaymentRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('pay', $expense);

        return ExpenseResource::make($this->service->pay($expense, $request->user(), $request->validated()));
    }
}
