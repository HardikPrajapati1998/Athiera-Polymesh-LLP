<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Production planning (PPC): works backwards from the bag count to the kg of granules, then turns confirmed sales orders
 * into work orders per stage and purchase indents for material shortfalls (MRP).
 */
class PlanningService
{
    /** Stage wastage % used when the spec has no BOM wastage defined. */
    private const DEFAULT_WASTAGE = ['extrusion' => 3.0, 'weaving' => 2.0, 'stitching' => 3.0, 'packing' => 0.0];

    public function __construct(private StockService $stock, private DocumentNumberService $numbers, private AuditLogger $audit) {}

    /**
     * Blueprint planning calculation for one order line.
     *
     * @return array<string, mixed>
     */
    public function calculate(int $bagSpecId, int $qtyBags, ?int $recipeId = null, ?float $freeStock = null): array
    {
        $spec = DB::table('erp_bag_specs')->where('id', $bagSpecId)->first() ?? throw ValidationException::withMessages(['bag_spec_id' => 'Bag spec not found.']);
        $wastage = $this->wastage($bagSpecId);
        $free = $freeStock ?? $this->freeFinishedStock($bagSpecId);
        $bags = max(0, $qtyBags - (int) floor($free));

        $stitchingKeep = 1 - $wastage['stitching'] / 100;
        $weavingKeep = 1 - $wastage['weaving'] / 100;
        $extrusionKeep = 1 - $wastage['extrusion'] / 100;

        $fabricMeters = $bags * ((float) $spec->length_cm / 100) / $stitchingKeep;
        $fabricKg = $bags * ((float) $spec->bag_weight_g / 1000) / $stitchingKeep;
        $tapeKg = $fabricKg / $weavingKeep;
        $granuleKg = $tapeKg / $extrusionKeep;

        return [
            'bag_spec_id' => $bagSpecId, 'qty_bags' => $qtyBags, 'free_stock_bags' => $free, 'bags_required' => $bags, 'wastage_percent' => $wastage,
            'fabric_meters' => round($fabricMeters, 3), 'fabric_kg' => round($fabricKg, 3), 'tape_kg' => round($tapeKg, 3), 'granules_kg' => round($granuleKg, 3),
            'recipe' => $this->recipeSplit($recipeId, $granuleKg), 'consumables' => $this->consumables($bagSpecId, $bags, $tapeKg, $fabricKg),
        ];
    }

    /**
     * Net material requirement of a sales order against stock and open purchase orders.
     *
     * @return array<string, mixed>
     */
    public function materialRequirements(int $salesOrderId): array
    {
        $lines = DB::table('erp_sales_order_lines')->where('sales_order_id', $salesOrderId)->get();
        $needs = [];
        $plans = [];

        foreach ($lines as $line) {
            $pending = max(0, (int) $line->qty_bags - (int) $line->dispatched_bags);
            $plan = $this->calculate($line->bag_spec_id, $pending);
            $plans[] = ['sales_order_line_id' => $line->id] + $plan;

            foreach ([...$plan['recipe'], ...$plan['consumables']] as $need) {
                $needs[$need['item_id']] = ($needs[$need['item_id']] ?? 0) + $need['qty'];
            }
        }

        $materials = [];

        foreach ($needs as $itemId => $required) {
            $item = DB::table('erp_items')->where('id', $itemId)->first(['code', 'name', 'base_uom']);
            $onHand = $this->stock->balance($itemId)['kg'];
            $onHand = $item->base_uom === 'kg' ? $onHand : $this->stock->balance($itemId)['pcs'];
            $onOrder = (float) DB::table('erp_po_lines')->join('erp_purchase_orders', 'erp_purchase_orders.id', '=', 'erp_po_lines.purchase_order_id')
                ->where('erp_po_lines.item_id', $itemId)->whereIn('erp_purchase_orders.status', ['approved', 'partly_received'])->selectRaw('COALESCE(SUM(qty - received_qty), 0) as open')->value('open');
            $materials[] = [
                'item_id' => $itemId, 'item_code' => $item->code, 'item_name' => $item->name, 'uom' => $item->base_uom, 'required' => round($required, 3), 'on_hand' => $onHand, 'on_order' => round($onOrder, 3),
                'shortfall' => round(max(0, $required - $onHand - $onOrder), 3),
            ];
        }

        return ['sales_order_id' => $salesOrderId, 'lines' => $plans, 'materials' => $materials];
    }

    /**
     * Creates an MRP purchase indent for the shortfalls of a sales order.
     *
     * @return array{indent_id: int|null, lines: int}
     */
    public function createIndent(int $salesOrderId, User $actor): array
    {
        $shortfalls = collect($this->materialRequirements($salesOrderId)['materials'])->where('shortfall', '>', 0)->values();

        if ($shortfalls->isEmpty()) {
            return ['indent_id' => null, 'lines' => 0];
        }

        return DB::transaction(function () use ($shortfalls, $salesOrderId, $actor): array {
            $order = DB::table('erp_sales_orders')->where('id', $salesOrderId)->first();
            $id = (int) DB::table('erp_indents')->insertGetId([
                'indent_no' => $this->numbers->next('IND', $order->plant_id), 'indent_date' => now()->toDateString(), 'department' => 'Production', 'priority' => 'high', 'source' => 'mrp',
                'notes' => "MRP shortfall for {$order->so_no}", 'status' => 'draft', 'plant_id' => $order->plant_id, 'company_id' => $order->company_id,
                'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($shortfalls as $row) {
                DB::table('erp_indent_lines')->insert(['indent_id' => $id, 'item_id' => $row['item_id'], 'qty' => $row['shortfall'], 'notes' => 'Auto-generated by MRP', 'created_at' => now(), 'updated_at' => now()]);
            }

            $this->audit->record($actor, 'erp.planning.indent-generated', null, [], ['indent_id' => $id, 'sales_order_id' => $salesOrderId], ['resource' => 'indents']);

            return ['indent_id' => $id, 'lines' => $shortfalls->count()];
        });
    }

    /**
     * One work order per stage and sales order line; stages that already have an open work order are skipped.
     *
     * @return list<int> ids of created work orders
     */
    public function generateWorkOrders(int $salesOrderId, User $actor): array
    {
        $order = DB::table('erp_sales_orders')->where('id', $salesOrderId)->first() ?? throw ValidationException::withMessages(['sales_order_id' => 'Sales order not found.']);

        if (! in_array($order->status, ['confirmed', 'in_production', 'partly_dispatched'], true)) {
            throw ValidationException::withMessages(['sales_order_id' => 'Work orders can only be generated for a confirmed sales order.']);
        }

        return DB::transaction(function () use ($order, $actor): array {
            $created = [];

            foreach (DB::table('erp_sales_order_lines')->where('sales_order_id', $order->id)->get() as $line) {
                $pending = max(0, (int) $line->qty_bags - (int) $line->dispatched_bags);
                $plan = $this->calculate($line->bag_spec_id, $pending);

                if ($plan['bags_required'] <= 0) {
                    continue;
                }

                $recipeId = $this->activeRecipeId();
                $quantities = [
                    'extrusion' => [$plan['tape_kg'], 'kg', $this->stock->wipItemId('tape_bobbin')],
                    'weaving' => [$plan['fabric_meters'], 'meter', $this->stock->wipItemId('fabric_roll')],
                    'stitching' => [$plan['bags_required'], 'piece', $this->stock->bagItemId($line->bag_spec_id)],
                    'packing' => [$plan['bags_required'], 'piece', $this->stock->bagItemId($line->bag_spec_id)],
                ];

                foreach ($quantities as $stage => [$qty, $uom, $itemId]) {
                    if (DB::table('erp_work_orders')->where('sales_order_line_id', $line->id)->where('stage', $stage)->whereNotIn('status', ['cancelled', 'closed_short'])->exists()) {
                        continue;
                    }

                    $created[] = (int) DB::table('erp_work_orders')->insertGetId([
                        'wo_no' => $this->numbers->next('WO', $order->plant_id), 'sales_order_line_id' => $line->id, 'bag_spec_id' => $line->bag_spec_id, 'stage' => $stage,
                        'recipe_id' => $stage === 'extrusion' ? $recipeId : null, 'output_item_id' => $itemId, 'planned_qty' => $qty, 'planned_uom' => $uom, 'planned_start' => now(),
                        'planned_end' => $line->delivery_date, 'status' => 'planned', 'plant_id' => $order->plant_id, 'company_id' => $order->company_id,
                        'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $this->audit->record($actor, 'erp.planning.work-orders-generated', null, [], ['sales_order_id' => $order->id, 'work_orders' => $created], ['resource' => 'work-orders']);

            return $created;
        });
    }

    /**
     * Bags of the spec sitting in finished goods that no sales order line has claimed.
     */
    public function freeFinishedStock(int $bagSpecId): int
    {
        return (int) DB::table('erp_bales')->where('bag_spec_id', $bagSpecId)->where('status', 'in_stock')->where('qc_status', 'pass')->whereNull('sales_order_line_id')->sum('bag_count');
    }

    /**
     * Standard wastage % per stage: the highest BOM wastage defined on the spec for the stage, otherwise the default.
     *
     * @return array<string, float>
     */
    public function wastage(int $bagSpecId): array
    {
        $result = self::DEFAULT_WASTAGE;

        foreach (DB::table('erp_boms')->where('bag_spec_id', $bagSpecId)->where('is_active', true)->whereNull('deleted_at')->groupBy('stage')->selectRaw('stage, MAX(std_wastage_percent) as wastage')->get() as $row) {
            if ((float) $row->wastage > 0) {
                $result[$row->stage] = (float) $row->wastage;
            }
        }

        return $result;
    }

    /**
     * @return list<array{item_id: int, item_code: string, percent: float, qty: float}>
     */
    private function recipeSplit(?int $recipeId, float $granuleKg): array
    {
        $recipeId ??= $this->activeRecipeId();

        if ($recipeId === null) {
            return [];
        }

        return DB::table('erp_recipe_lines')->join('erp_items', 'erp_items.id', '=', 'erp_recipe_lines.item_id')->where('recipe_id', $recipeId)
            ->get(['erp_items.id as item_id', 'erp_items.code', 'erp_recipe_lines.percent'])
            ->map(fn (object $line): array => ['item_id' => (int) $line->item_id, 'item_code' => $line->code, 'percent' => (float) $line->percent, 'qty' => round($granuleKg * (float) $line->percent / 100, 3)])->all();
    }

    /**
     * Consumable norms from the spec's BOM: per bag for stitching and packing, per kg of tape or fabric for the earlier stages.
     *
     * @return list<array{item_id: int, item_code: string, stage: string, qty: float}>
     */
    private function consumables(int $bagSpecId, int $bags, float $tapeKg, float $fabricKg): array
    {
        return DB::table('erp_boms')->join('erp_items', 'erp_items.id', '=', 'erp_boms.input_item_id')->where('bag_spec_id', $bagSpecId)->where('erp_boms.is_active', true)->whereNull('erp_boms.deleted_at')->get(['erp_boms.*', 'erp_items.code'])
            ->map(function (object $bom) use ($bags, $tapeKg, $fabricKg): array {
                $base = match ($bom->stage) {
                    'extrusion' => $tapeKg,
                    'weaving' => $fabricKg,
                    default => $bags,
                };

                return ['item_id' => (int) $bom->input_item_id, 'item_code' => $bom->code, 'stage' => $bom->stage, 'qty' => round($base * (float) $bom->qty_per_unit, 3)];
            })->all();
    }

    private function activeRecipeId(): ?int
    {
        $id = DB::table('erp_recipes')->where('is_active', true)->whereNull('deleted_at')->whereDate('effective_from', '<=', now()->toDateString())->orderByDesc('effective_from')->orderByDesc('version')->value('id');

        return $id === null ? null : (int) $id;
    }
}
