<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Standard cost per bag and per kg: granule mix cost grossed up for yield, conversion cost per stage, consumables, packing and freight.
 * Powers costed quotations and granule price simulation.
 */
class CostingService
{
    public function __construct(private StockService $stock, private PlanningService $planning) {}

    /**
     * @param  array<int, float>  $rateOverrides  item id => rate per kg, used by price simulation
     * @return array<string, mixed>
     */
    public function standardCost(int $bagSpecId, ?int $recipeId = null, array $rateOverrides = []): array
    {
        $spec = DB::table('erp_bag_specs')->where('id', $bagSpecId)->first() ?? throw ValidationException::withMessages(['bag_spec_id' => 'Bag spec not found.']);
        $wastage = $this->planning->wastage($bagSpecId);
        $bagKg = (float) $spec->bag_weight_g / 1000;

        $fabricKg = $bagKg / (1 - $wastage['stitching'] / 100);
        $tapeKg = $fabricKg / (1 - $wastage['weaving'] / 100);
        $granuleKg = $tapeKg / (1 - $wastage['extrusion'] / 100);

        $recipeId ??= DB::table('erp_recipes')->where('is_active', true)->whereNull('deleted_at')->whereDate('effective_from', '<=', now()->toDateString())->orderByDesc('effective_from')->value('id');
        $mixRate = 0.0;
        $mix = [];

        if ($recipeId !== null) {
            foreach (DB::table('erp_recipe_lines')->where('recipe_id', $recipeId)->get() as $line) {
                $rate = $rateOverrides[$line->item_id] ?? $this->stock->valuationRate($line->item_id);
                $mixRate += $rate * (float) $line->percent / 100;
                $mix[] = ['item_id' => (int) $line->item_id, 'percent' => (float) $line->percent, 'rate' => round($rate, 4)];
            }
        }

        $material = $mixRate * $granuleKg;
        $kgAtStage = ['extrusion' => $tapeKg, 'weaving' => $fabricKg, 'stitching' => $bagKg, 'packing' => $bagKg];
        $conversion = 0.0;
        $stages = [];

        foreach ($kgAtStage as $stage => $kg) {
            $rate = $this->stageRate($stage, ['power', 'labour', 'overhead']);
            $stages[$stage] = round($rate * $kg, 4);
            $conversion += $rate * $kg;
        }

        $consumables = 0.0;

        foreach (DB::table('erp_boms')->where('bag_spec_id', $bagSpecId)->whereIn('stage', ['stitching', 'packing'])->where('is_active', true)->whereNull('deleted_at')->get() as $bom) {
            $consumables += (float) $bom->qty_per_unit * ($rateOverrides[$bom->input_item_id] ?? $this->stock->valuationRate($bom->input_item_id));
        }

        $consumables += $this->stageRate('stitching', ['consumables']) * $bagKg;
        $packing = $this->stageRate('packing', ['packing']) * $bagKg;
        $freight = $this->stageRate('packing', ['freight']) * $bagKg;
        $perBag = $material + $conversion + $consumables + $packing + $freight;

        return [
            'bag_spec_id' => $bagSpecId, 'bag_weight_kg' => round($bagKg, 4), 'granule_kg_per_bag' => round($granuleKg, 4), 'overall_yield' => round($bagKg / $granuleKg, 4),
            'mix_rate_per_kg' => round($mixRate, 4), 'mix' => $mix, 'material' => round($material, 4), 'conversion' => round($conversion, 4), 'conversion_by_stage' => $stages,
            'consumables' => round($consumables, 4), 'packing' => round($packing, 4), 'freight' => round($freight, 4),
            'cost_per_bag' => round($perBag, 4), 'cost_per_kg' => $bagKg > 0 ? round($perBag / $bagKg, 4) : 0,
        ];
    }

    /**
     * Costed quotation rate: standard cost plus margin.
     *
     * @return array<string, mixed>
     */
    public function quote(int $bagSpecId, int $qtyBags, float $marginPercent, ?int $recipeId = null): array
    {
        $cost = $this->standardCost($bagSpecId, $recipeId);
        $rateBag = round($cost['cost_per_bag'] * (1 + $marginPercent / 100), 4);
        $bagKg = $cost['bag_weight_kg'];

        return $cost + [
            'margin_percent' => $marginPercent, 'rate_per_bag' => $rateBag, 'rate_per_kg' => $bagKg > 0 ? round($rateBag / $bagKg, 4) : 0,
            'qty_bags' => $qtyBags, 'qty_kg' => round($qtyBags * $bagKg, 3), 'amount' => round($rateBag * $qtyBags, 2),
        ];
    }

    /**
     * Effect of a new granule price on every approved bag spec.
     *
     * @return list<array<string, mixed>>
     */
    public function simulate(int $itemId, float $newRate): array
    {
        $rows = [];

        foreach (DB::table('erp_bag_specs')->where('is_active', true)->where('approval_status', 'approved')->whereNull('deleted_at')->get(['id', 'spec_code', 'version']) as $spec) {
            $before = $this->standardCost($spec->id);
            $after = $this->standardCost($spec->id, null, [$itemId => $newRate]);
            $rows[] = [
                'bag_spec_id' => $spec->id, 'spec_code' => $spec->spec_code, 'version' => $spec->version, 'cost_per_bag_before' => $before['cost_per_bag'], 'cost_per_bag_after' => $after['cost_per_bag'],
                'change_per_bag' => round($after['cost_per_bag'] - $before['cost_per_bag'], 4), 'cost_per_kg_before' => $before['cost_per_kg'], 'cost_per_kg_after' => $after['cost_per_kg'],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $components
     */
    private function stageRate(string $stage, array $components): float
    {
        $total = 0.0;

        foreach ($components as $component) {
            $total += (float) (DB::table('erp_cost_rates')->where(['stage' => $stage, 'component' => $component, 'is_active' => true])->whereNull('deleted_at')
                ->whereDate('effective_from', '<=', now()->toDateString())->orderByDesc('effective_from')->value('rate_per_kg') ?? 0);
        }

        return $total;
    }
}
