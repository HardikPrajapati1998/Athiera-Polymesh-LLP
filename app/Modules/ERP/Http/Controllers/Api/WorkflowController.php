<?php

namespace App\Modules\ERP\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\ERP\Services\GrnService;
use App\Modules\ERP\Services\ProductionService;
use App\Modules\ERP\Services\QualityService;
use App\Modules\ERP\Services\ResourceService;
use App\Modules\ERP\Services\SalesService;
use App\Modules\ERP\Services\ShopFloorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Document workflow actions that post stock or change status beyond simple transitions.
 */
class WorkflowController extends Controller
{
    public function __construct(
        private ResourceService $resources,
        private GrnService $grns,
        private SalesService $sales,
        private QualityService $quality,
        private ShopFloorService $shopFloor,
        private ProductionService $production,
    ) {}

    public function grnSubmit(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'grns.submit');
        $this->grns->submit($id, $request->user());

        return $this->shown($request, 'grns', $id);
    }

    public function grnAccept(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'grns.accept');
        $data = $request->validate(['accepted' => ['sometimes', 'array'], 'accepted.*' => ['numeric', 'min:0']]);
        $this->grns->accept($id, $data['accepted'] ?? [], $request->user());

        return $this->shown($request, 'grns', $id);
    }

    public function salesOrderConfirm(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'sales-orders.confirm');
        $result = $this->sales->confirm($id, $request->user());

        return response()->json(['data' => $this->resources->show('sales-orders', $id, $request->user()), 'credit' => $result]);
    }

    public function salesOrderOverrideCredit(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'sales-orders.override-credit');
        $this->sales->overrideCredit($id, $request->user());

        return $this->shown($request, 'sales-orders', $id);
    }

    public function dispatchLoad(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'dispatches.load');
        $code = $request->validate(['code' => ['required', 'string', 'max:60']])['code'];

        return response()->json(['data' => $this->sales->loadBale($id, trim($code), $request->user())]);
    }

    public function dispatchUnload(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'dispatches.load');
        $baleId = $request->validate(['bale_id' => ['required', 'integer']])['bale_id'];
        $this->sales->unloadBale($id, $baleId, $request->user());

        return $this->shown($request, 'dispatches', $id);
    }

    public function dispatchInvoice(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'dispatches.invoice');
        $invoiceId = $this->sales->invoiceDispatch($id, $request->user());

        return response()->json(['data' => $this->resources->show('invoices', $invoiceId, $request->user())], 201);
    }

    public function dispatchDeliver(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'dispatches.deliver');
        $data = $request->validate(['pod_remarks' => ['nullable', 'string', 'max:255']]);
        $this->sales->deliver($id, $data['pod_remarks'] ?? null, $request->user());

        return $this->shown($request, 'dispatches', $id);
    }

    public function invoiceEinvoice(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'invoices.einvoice');
        $data = $request->validate(['irn' => ['required', 'string', 'max:80'], 'ack_no' => ['nullable', 'string', 'max:40'], 'qr_code' => ['nullable', 'string', 'max:5000']]);
        $this->sales->recordEinvoice($id, $data, $request->user());

        return $this->shown($request, 'invoices', $id);
    }

    public function qcDecide(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'qc-inspections.decide');
        $data = $request->validate([
            'decision' => ['required', 'in:pass,hold,reject,downgrade'], 'remarks' => ['nullable', 'string', 'max:3000'], 'results' => ['sometimes', 'array'],
            'results.*.param_id' => ['nullable', 'integer', 'exists:erp_qc_plan_params,id'], 'results.*.param_name' => ['nullable', 'string', 'max:100'], 'results.*.value' => ['nullable', 'numeric'],
        ]);
        $result = $this->quality->decide($id, $data['decision'], $data['results'] ?? [], $data['remarks'] ?? null, $request->user());

        return response()->json(['data' => $this->resources->show('qc-inspections', $id, $request->user()), 'outcome' => $result]);
    }

    public function reprocessComplete(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'reprocess-jobs.complete');
        $this->shopFloor->completeReprocess($id, $request->user());

        return $this->shown($request, 'reprocess-jobs', $id);
    }

    public function pmComplete(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'pm-schedules.complete');
        $this->shopFloor->completePm($id, $request->user());

        return $this->shown($request, 'pm-schedules', $id);
    }

    public function breakdownClose(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'breakdowns.close');
        $data = $request->validate(['root_cause' => ['nullable', 'string', 'max:3000'], 'downtime_minutes' => ['nullable', 'integer', 'min:0']]);
        $this->shopFloor->closeBreakdown($id, $data['root_cause'] ?? null, $data['downtime_minutes'] ?? null, $request->user());

        return $this->shown($request, 'breakdowns', $id);
    }

    public function productionShow(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'production-entries.view');

        return response()->json(['data' => $this->production->show($id)]);
    }

    public function productionStore(Request $request): JsonResponse
    {
        $this->allow($request, 'production-entries.create');
        $result = $this->production->create($this->productionPayload($request, true), $request->user());

        return response()->json(['data' => $this->production->show($result['id']), 'duplicate' => $result['duplicate']], $result['duplicate'] ? 200 : 201);
    }

    public function productionUpdate(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'production-entries.update');
        $this->production->update($id, $this->productionPayload($request, false), $request->user());

        return response()->json(['data' => $this->production->show($id)]);
    }

    public function productionSubmit(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'production-entries.update');
        $this->production->submit($id, $request->user());

        return response()->json(['data' => $this->production->show($id)]);
    }

    public function productionVerify(Request $request, int $id): JsonResponse
    {
        $this->allow($request, 'production-entries.verify');
        $this->production->verify($id, $request->user());

        return response()->json(['data' => $this->production->show($id)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function productionPayload(Request $request, bool $creating): array
    {
        return $request->validate([
            'work_order_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:erp_work_orders,id'], 'machine_id' => ['nullable', 'integer', 'exists:erp_machines,id'],
            'shift_id' => ['nullable', 'integer', 'exists:hrms_shifts,id'], 'operator_id' => ['nullable', 'integer', 'exists:hrms_employees,id'], 'entry_date' => [$creating ? 'required' : 'sometimes', 'date'],
            'run_minutes' => ['nullable', 'integer', 'min:0'], 'downtime_minutes' => ['nullable', 'integer', 'min:0'], 'remarks' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['nullable', 'string', 'max:80'],
            'inputs' => ['required', 'array', 'min:1'], 'inputs.*.type' => ['required', 'in:lot,bobbin,roll,stitched'], 'inputs.*.id' => ['required', 'integer', 'min:1'],
            'inputs.*.qty_kg' => ['nullable', 'numeric', 'min:0'], 'inputs.*.qty_pcs' => ['nullable', 'numeric', 'min:0'],
            'bobbins' => ['sometimes', 'array'], 'bobbins.*.net_kg' => ['required', 'numeric', 'min:0.001'], 'bobbins.*.bobbin_no' => ['nullable', 'string', 'max:50', 'unique:erp_bobbins,bobbin_no'],
            'bobbins.*.denier' => ['nullable', 'integer', 'min:0'], 'bobbins.*.tape_width_mm' => ['nullable', 'numeric', 'min:0'], 'bobbins.*.colour' => ['nullable', 'string', 'max:60'],
            'rolls' => ['sometimes', 'array'], 'rolls.*.meters' => ['required', 'numeric', 'min:0.001'], 'rolls.*.net_kg' => ['required', 'numeric', 'min:0.001'], 'rolls.*.roll_no' => ['nullable', 'string', 'max:50', 'unique:erp_fabric_rolls,roll_no'],
            'rolls.*.gross_kg' => ['nullable', 'numeric', 'min:0'], 'rolls.*.width_cm' => ['nullable', 'numeric', 'min:0'], 'rolls.*.ppi' => ['nullable', 'integer', 'min:0'], 'rolls.*.loom_id' => ['nullable', 'integer', 'exists:erp_machines,id'],
            'bales' => ['sometimes', 'array'], 'bales.*.bag_count' => ['required', 'integer', 'min:1'], 'bales.*.net_kg' => ['required', 'numeric', 'min:0.001'], 'bales.*.gross_kg' => ['nullable', 'numeric', 'min:0'],
            'bales.*.bale_no' => ['nullable', 'string', 'max:50', 'unique:erp_bales,bale_no'], 'bales.*.sales_order_line_id' => ['nullable', 'integer', 'exists:erp_sales_order_lines,id'],
            'output_pcs' => ['nullable', 'numeric', 'min:0'], 'output_kg' => ['nullable', 'numeric', 'min:0'],
            'wastages' => ['sometimes', 'array'], 'wastages.*.reason_code_id' => ['required', 'integer', 'exists:erp_reason_codes,id'], 'wastages.*.qty_kg' => ['required', 'numeric', 'min:0'],
            'batch' => ['sometimes', 'array'], 'batch.recipe_id' => ['nullable', 'integer', 'exists:erp_recipes,id'], 'batch.actual_mix' => ['nullable', 'array'], 'batch.temp_zones' => ['nullable', 'array'],
            'batch.stretch_ratio' => ['nullable', 'numeric'], 'batch.line_speed' => ['nullable', 'numeric'],
        ]);
    }

    private function allow(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasPermissionTo("erp.{$permission}"), 403, 'You do not have permission to perform this action.');
    }

    private function shown(Request $request, string $resource, int $id): JsonResponse
    {
        return response()->json(['data' => $this->resources->show($resource, $id, $request->user())]);
    }
}
