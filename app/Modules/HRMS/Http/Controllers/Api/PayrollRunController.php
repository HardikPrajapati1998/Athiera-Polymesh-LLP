<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\PayrollItemAdjustRequest;
use App\Modules\HRMS\Http\Requests\PayrollRunRequest;
use App\Modules\HRMS\Http\Resources\PayrollItemResource;
use App\Modules\HRMS\Http\Resources\PayrollRunResource;
use App\Modules\HRMS\Models\PayrollItem;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Services\PayrollExportService;
use App\Modules\HRMS\Services\PayrollRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollRunController extends Controller
{
    public function __construct(private PayrollRunService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PayrollRun::class);

        return PayrollRunResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(PayrollRunRequest $request): JsonResponse
    {
        $this->authorize('create', PayrollRun::class);
        $data = $request->validated();

        return PayrollRunResource::make($this->service->create($request->user(), $data['company_id'], $data['period'], $data['note'] ?? null))->response()->setStatusCode(201);
    }

    public function show(PayrollRun $run): PayrollRunResource
    {
        $this->authorize('view', $run);

        return PayrollRunResource::make($run->load('company:id,name,code'));
    }

    public function destroy(Request $request, PayrollRun $run): JsonResponse
    {
        $this->authorize('delete', $run);
        $this->service->delete($request->user(), $run);

        return response()->json(['message' => 'Payroll run deleted.']);
    }

    public function items(Request $request, PayrollRun $run): AnonymousResourceCollection
    {
        $this->authorize('view', $run);

        return PayrollItemResource::collection($this->service->items($run, $request->query()));
    }

    public function calculate(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('update', $run);

        return PayrollRunResource::make($this->service->calculate($request->user(), $run));
    }

    public function validateRun(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('update', $run);

        return PayrollRunResource::make($this->service->validate($request->user(), $run));
    }

    public function review(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('update', $run);

        return PayrollRunResource::make($this->service->review($request->user(), $run));
    }

    public function approve(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('approve', $run);

        return PayrollRunResource::make($this->service->approve($request->user(), $run));
    }

    public function process(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('process', $run);

        return PayrollRunResource::make($this->service->process($request->user(), $run));
    }

    public function lock(Request $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('lock', $run);

        return PayrollRunResource::make($this->service->lock($request->user(), $run));
    }

    public function reopen(DecisionNoteRequest $request, PayrollRun $run): PayrollRunResource
    {
        $this->authorize('update', $run);

        return PayrollRunResource::make($this->service->reopen($request->user(), $run, $request->validated('note')));
    }

    public function adjustItem(PayrollItemAdjustRequest $request, PayrollItem $item): PayrollItemResource
    {
        $this->authorize('update', $item->run);

        return PayrollItemResource::make($this->service->adjustItem($request->user(), $item, (float) $request->validated('amount'), $request->validated('reason')));
    }

    public function bankStatement(Request $request, PayrollRun $run, PayrollExportService $export): StreamedResponse
    {
        $this->authorize('export', $run);

        return $export->bankStatement($run, $request->user());
    }
}
