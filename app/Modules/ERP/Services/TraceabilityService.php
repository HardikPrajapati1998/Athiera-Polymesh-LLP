<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Complaint tracing over erp_consumption_links: bale -> stitched batch -> roll -> bobbin -> granule lot -> supplier GRN,
 * and forward from a lot to every bale that consumed it.
 */
class TraceabilityService
{
    private const MAX_DEPTH = 12;

    /**
     * @return array<string, mixed>
     */
    public function backward(string $type, string $code): array
    {
        $id = $this->resolve($type, $code);

        return $this->node($type, $id, 0, []);
    }

    /**
     * @return array<string, mixed>
     */
    public function forward(int $lotId): array
    {
        $lot = DB::table('erp_lots')->where('id', $lotId)->first() ?? throw ValidationException::withMessages(['id' => 'Lot not found.']);
        $bales = [];
        $frontier = [['lot', $lotId]];
        $seen = [];

        for ($depth = 0; $depth < self::MAX_DEPTH && $frontier !== []; $depth++) {
            $next = [];

            foreach ($frontier as [$type, $id]) {
                foreach (DB::table('erp_consumption_links')->where('input_type', $type)->where('input_id', $id)->get() as $link) {
                    $key = "{$link->output_type}:{$link->output_id}";

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;
                    $next[] = [$link->output_type, (int) $link->output_id];

                    if ($link->output_type === 'bale') {
                        $bale = DB::table('erp_bales')->where('id', $link->output_id)->first(['id', 'bale_no', 'status', 'dispatch_id', 'bag_count']);
                        $dispatch = $bale->dispatch_id === null ? null : DB::table('erp_dispatches')->join('erp_parties', 'erp_parties.id', '=', 'erp_dispatches.party_id')->where('erp_dispatches.id', $bale->dispatch_id)->first(['dispatch_no', 'erp_parties.name as customer']);
                        $bales[$bale->id] = ['bale_no' => $bale->bale_no, 'status' => $bale->status, 'bag_count' => $bale->bag_count, 'dispatch_no' => $dispatch?->dispatch_no, 'customer' => $dispatch?->customer];
                    }
                }
            }

            $frontier = $next;
        }

        return ['lot' => $this->label('lot', $lotId), 'bales' => array_values($bales)];
    }

    private function resolve(string $type, string $code): int
    {
        $column = ['bale' => ['erp_bales', 'bale_no'], 'roll' => ['erp_fabric_rolls', 'roll_no'], 'bobbin' => ['erp_bobbins', 'bobbin_no'], 'lot' => ['erp_lots', 'lot_no']][$type] ?? null;

        if ($column === null) {
            throw ValidationException::withMessages(['type' => 'Trace a bale, roll, bobbin or lot.']);
        }

        $id = DB::table($column[0])->where($column[1], $code)->value('id') ?? (ctype_digit($code) ? DB::table($column[0])->where('id', (int) $code)->value('id') : null);

        return $id === null ? throw ValidationException::withMessages(['code' => "No {$type} found for '{$code}'."]) : (int) $id;
    }

    /**
     * @param  array<string, bool>  $path
     * @return array<string, mixed>
     */
    private function node(string $type, int $id, int $depth, array $path): array
    {
        $key = "{$type}:{$id}";
        $node = $this->label($type, $id);

        if ($depth >= self::MAX_DEPTH || isset($path[$key])) {
            return $node + ['inputs' => []];
        }

        $inputs = DB::table('erp_consumption_links')->where('output_type', $type)->where('output_id', $id)->get()
            ->map(fn (object $link): array => $this->node($link->input_type, (int) $link->input_id, $depth + 1, $path + [$key => true]) + ['qty_kg' => (float) $link->qty_kg])->all();

        return $node + ['inputs' => $inputs];
    }

    /**
     * @return array<string, mixed>
     */
    private function label(string $type, int $id): array
    {
        $base = ['type' => $type, 'id' => $id];

        return match ($type) {
            'bale' => $base + ['label' => DB::table('erp_bales')->where('id', $id)->value('bale_no')],
            'roll' => $base + ['label' => DB::table('erp_fabric_rolls')->where('id', $id)->value('roll_no')],
            'bobbin' => $base + ['label' => DB::table('erp_bobbins')->where('id', $id)->value('bobbin_no')],
            'stitched' => $base + ['label' => 'Stitching '.DB::table('erp_production_entries')->where('id', $id)->value('entry_no')],
            'lot' => $this->lotLabel($base, $id),
            default => $base + ['label' => "{$type} #{$id}"],
        };
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function lotLabel(array $base, int $id): array
    {
        $lot = DB::table('erp_lots')->where('id', $id)->first();

        if ($lot === null) {
            return $base + ['label' => "lot #{$id}"];
        }

        $grn = $lot->source_type === 'grn' && $lot->source_id !== null
            ? DB::table('erp_grns')->join('erp_parties', 'erp_parties.id', '=', 'erp_grns.supplier_id')->where('erp_grns.id', $lot->source_id)->first(['grn_no', 'invoice_no', 'erp_parties.name as supplier'])
            : null;

        $label = $base + ['label' => $lot->lot_no, 'grn_no' => $grn?->grn_no, 'supplier' => $grn?->supplier, 'supplier_invoice' => $grn?->invoice_no, 'source_type' => $lot->source_type];

        return $lot->source_type === 'reprocess' && $lot->source_id !== null ? $label + ['reprocess' => $this->reprocessOrigin((int) $lot->source_id)] : $label;
    }

    /**
     * Scrap is pooled, so the origin is indicative: the job, what it consumed and the production entries that sent scrap to the store before it ran.
     *
     * @return array<string, mixed>
     */
    private function reprocessOrigin(int $jobId): array
    {
        $job = DB::table('erp_reprocess_jobs')->where('id', $jobId)->first(['job_no', 'created_at']);

        if ($job === null) {
            return [];
        }

        return [
            'job_no' => $job->job_no,
            'scrap_issued' => DB::table('erp_reprocess_inputs')->join('erp_items', 'erp_items.id', '=', 'erp_reprocess_inputs.item_id')->where('reprocess_job_id', $jobId)->get(['erp_items.name as item', 'qty_kg'])->all(),
            'scrap_came_from' => DB::table('erp_wastage_entries')->join('erp_production_entries', 'erp_production_entries.id', '=', 'erp_wastage_entries.production_entry_id')
                ->where('erp_wastage_entries.sent_to_scrap_store', true)->where('erp_production_entries.status', 'verified')->where('erp_wastage_entries.created_at', '<=', $job->created_at)
                ->orderByDesc('erp_wastage_entries.id')->limit(10)->get(['erp_production_entries.entry_no', 'erp_wastage_entries.qty_kg'])->all(),
        ];
    }
}
