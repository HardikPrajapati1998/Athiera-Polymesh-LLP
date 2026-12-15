<?php

namespace App\Modules\ERP\Http\Controllers\Api;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Modules\ERP\Services\CostingService;
use App\Modules\ERP\Services\DashboardService;
use App\Modules\ERP\Services\PlanningService;
use App\Modules\ERP\Services\SalesService;
use App\Modules\ERP\Services\StockService;
use App\Modules\ERP\Services\TraceabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Calculations and cross-document views: planning, costing, stock, traceability, dashboard and reports.
 */
class InsightController extends Controller
{
    public function __construct(
        private PlanningService $planning,
        private CostingService $costing,
        private StockService $stock,
        private TraceabilityService $trace,
        private DashboardService $dashboard,
        private SalesService $sales,
    ) {}

    public function calculate(Request $request): JsonResponse
    {
        $this->allow($request, 'planning.view');
        $data = $request->validate(['bag_spec_id' => ['required', 'integer', 'exists:erp_bag_specs,id'], 'qty_bags' => ['required', 'integer', 'min:1'], 'recipe_id' => ['nullable', 'integer', 'exists:erp_recipes,id'], 'free_stock' => ['nullable', 'numeric', 'min:0']]);

        return response()->json(['data' => $this->planning->calculate($data['bag_spec_id'], $data['qty_bags'], $data['recipe_id'] ?? null, isset($data['free_stock']) ? (float) $data['free_stock'] : null)]);
    }

    public function requirements(Request $request, int $salesOrder): JsonResponse
    {
        $this->allow($request, 'planning.view');
        abort_unless(DB::table('erp_sales_orders')->where('id', $salesOrder)->exists(), 404);

        return response()->json(['data' => $this->planning->materialRequirements($salesOrder)]);
    }

    public function generateWorkOrders(Request $request): JsonResponse
    {
        $this->allow($request, 'planning.generate');
        $id = $request->validate(['sales_order_id' => ['required', 'integer', 'exists:erp_sales_orders,id']])['sales_order_id'];

        return response()->json(['data' => ['work_order_ids' => $this->planning->generateWorkOrders($id, $request->user())]], 201);
    }

    public function generateIndent(Request $request): JsonResponse
    {
        $this->allow($request, 'planning.generate');
        $id = $request->validate(['sales_order_id' => ['required', 'integer', 'exists:erp_sales_orders,id']])['sales_order_id'];

        return response()->json(['data' => $this->planning->createIndent($id, $request->user())], 201);
    }

    public function standardCost(Request $request, int $spec): JsonResponse
    {
        $this->allow($request, 'costing.view');
        abort_unless(DB::table('erp_bag_specs')->where('id', $spec)->exists(), 404);

        return response()->json(['data' => $this->costing->standardCost($spec, $request->integer('recipe_id') ?: null)]);
    }

    public function quote(Request $request): JsonResponse
    {
        $this->allow($request, 'costing.view');
        $data = $request->validate(['bag_spec_id' => ['required', 'integer', 'exists:erp_bag_specs,id'], 'qty_bags' => ['required', 'integer', 'min:1'], 'margin_percent' => ['required', 'numeric', 'min:0', 'max:500'], 'recipe_id' => ['nullable', 'integer', 'exists:erp_recipes,id']]);

        return response()->json(['data' => $this->costing->quote($data['bag_spec_id'], $data['qty_bags'], (float) $data['margin_percent'], $data['recipe_id'] ?? null)]);
    }

    public function simulate(Request $request): JsonResponse
    {
        $this->allow($request, 'costing.view');
        $data = $request->validate(['item_id' => ['required', 'integer', 'exists:erp_items,id'], 'new_rate' => ['required', 'numeric', 'min:0']]);

        return response()->json(['data' => $this->costing->simulate($data['item_id'], (float) $data['new_rate'])]);
    }

    public function stockSummary(Request $request): JsonResponse
    {
        $this->allow($request, 'stock.view');

        return response()->json(['data' => $this->stock->summary($request->query())]);
    }

    public function stockAdjust(Request $request): JsonResponse
    {
        $this->allow($request, 'stock.adjust');
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:erp_items,id'], 'store_id' => ['required', 'integer', 'exists:erp_stores,id'], 'lot_id' => ['nullable', 'integer', 'exists:erp_lots,id'],
            'qty_kg' => ['nullable', 'numeric'], 'qty_pcs' => ['nullable', 'numeric'], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $kg = (float) ($data['qty_kg'] ?? 0);
        $pcs = (float) ($data['qty_pcs'] ?? 0);
        abort_if($kg === 0.0 && $pcs === 0.0, 422, 'Enter a kg or pieces adjustment.');

        $id = DB::transaction(function () use ($data, $kg, $pcs, $request): int {
            $entry = $this->stock->post([
                'item_id' => $data['item_id'], 'store_id' => $data['store_id'], 'lot_id' => $data['lot_id'] ?? null, 'txn_type' => 'adjustment',
                'kg_in' => max($kg, 0), 'kg_out' => max(-$kg, 0), 'pcs_in' => max($pcs, 0), 'pcs_out' => max(-$pcs, 0), 'remarks' => $data['reason'],
            ]);
            app(AuditLogger::class)->record($request->user(), 'erp.stock.adjusted', null, [], $data, ['ledger_id' => $entry]);

            return $entry;
        });

        return response()->json(['data' => ['ledger_id' => $id, 'balance' => $this->stock->balance($data['item_id'], $data['store_id'], $data['lot_id'] ?? null)]], 201);
    }

    public function stockTransfer(Request $request): JsonResponse
    {
        $this->allow($request, 'stock.transfer');
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:erp_items,id'], 'from_store_id' => ['required', 'integer', 'exists:erp_stores,id', 'different:to_store_id'], 'to_store_id' => ['required', 'integer', 'exists:erp_stores,id'],
            'lot_id' => ['nullable', 'integer', 'exists:erp_lots,id'], 'qty_kg' => ['nullable', 'numeric', 'min:0'], 'qty_pcs' => ['nullable', 'numeric', 'min:0'],
        ]);
        $kg = (float) ($data['qty_kg'] ?? 0);
        $pcs = (float) ($data['qty_pcs'] ?? 0);
        abort_if($kg <= 0 && $pcs <= 0, 422, 'Enter a quantity to transfer.');

        DB::transaction(function () use ($data, $kg, $pcs): void {
            $rate = $this->stock->valuationRate($data['item_id']);
            $common = ['item_id' => $data['item_id'], 'lot_id' => $data['lot_id'] ?? null, 'txn_type' => 'transfer', 'rate' => $rate, 'remarks' => 'Inter-store transfer'];
            $this->stock->post($common + ['store_id' => $data['from_store_id'], 'kg_out' => $kg, 'pcs_out' => $pcs]);
            $this->stock->post($common + ['store_id' => $data['to_store_id'], 'kg_in' => $kg, 'pcs_in' => $pcs]);
        });

        return response()->json(['data' => ['from' => $this->stock->balance($data['item_id'], $data['from_store_id']), 'to' => $this->stock->balance($data['item_id'], $data['to_store_id'])]], 201);
    }

    public function traceBackward(Request $request): JsonResponse
    {
        $this->allow($request, 'traceability.view');
        $data = $request->validate(['type' => ['required', 'in:bale,roll,bobbin,lot'], 'code' => ['required', 'string', 'max:60']]);

        return response()->json(['data' => $this->trace->backward($data['type'], $data['code'])]);
    }

    public function traceForward(Request $request, int $lot): JsonResponse
    {
        $this->allow($request, 'traceability.view');

        return response()->json(['data' => $this->trace->forward($lot)]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $this->allow($request, 'dashboard.view');

        return response()->json(['data' => $this->dashboard->snapshot()]);
    }

    public function receivablesAgeing(Request $request): JsonResponse
    {
        $this->allow($request, 'reports.view');

        return response()->json(['data' => $this->sales->receivablesAgeing()]);
    }

    public function materialBalance(Request $request): JsonResponse
    {
        $this->allow($request, 'reports.view');
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return response()->json(['data' => $this->dashboard->materialBalance($data['from'] ?? null, $data['to'] ?? null)]);
    }

    private function allow(Request $request, string $permission): void
    {
        abort_unless(Auth::user()?->hasPermissionTo("erp.{$permission}") === true, 403, 'You do not have permission to perform this action.');
    }
}
