<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * QC decisions. A failed or held inspection changes the QC status of the inspected lot, bobbin, roll or bale,
 * and every consuming workflow (issue, weaving, stitching, packing, loading) refuses stock that is not 'pass'.
 */
class QualityService
{
    private const ENTITY_TABLES = ['lot' => 'erp_lots', 'bobbin' => 'erp_bobbins', 'roll' => 'erp_fabric_rolls', 'bale' => 'erp_bales'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  list<array{param_id?: int|null, param_name?: string|null, value: float|int|string|null}>  $results
     * @return array<string, mixed>
     */
    public function decide(int $inspectionId, string $decision, array $results, ?string $remarks, User $actor): array
    {
        return DB::transaction(function () use ($inspectionId, $decision, $results, $remarks, $actor): array {
            $inspection = DB::table('erp_qc_inspections')->where('id', $inspectionId)->first() ?? throw new NotFoundHttpException('Inspection not found.');

            if ($inspection->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'The inspection has already been decided or cancelled.']);
            }

            $this->assertEntityExists($inspection->entity_type, (int) $inspection->entity_id);
            $evaluated = $this->evaluate($inspectionId, $results);

            if ($decision === 'pass' && collect($evaluated)->contains(fn (array $row): bool => ! $row['in_tolerance'])) {
                $failed = collect($evaluated)->where('in_tolerance', false)->pluck('param_name')->implode(', ');

                throw ValidationException::withMessages(['decision' => "Out-of-tolerance values ({$failed}); choose hold, downgrade or reject."]);
            }

            DB::table('erp_qc_inspections')->where('id', $inspectionId)->update([
                'decision' => $decision, 'status' => 'decided', 'inspector_id' => $actor->getKey(), 'inspected_at' => now(), 'remarks' => $remarks ?? $inspection->remarks, 'updated_by' => $actor->getKey(), 'updated_at' => now(),
            ]);
            $this->applyToEntity($inspection->entity_type, (int) $inspection->entity_id, $decision);
            $this->audit->record($actor, 'erp.qc-inspections.decided', null, [], ['decision' => $decision], ['id' => $inspectionId, 'entity' => "{$inspection->entity_type}:{$inspection->entity_id}"]);

            return ['decision' => $decision, 'results' => $evaluated];
        });
    }

    /**
     * Stores the entered values and flags each against the plan's min/max.
     *
     * @param  list<array<string, mixed>>  $results
     * @return list<array{param_name: string|null, value: float|null, in_tolerance: bool}>
     */
    private function evaluate(int $inspectionId, array $results): array
    {
        if ($results !== []) {
            DB::table('erp_qc_results')->where('qc_inspection_id', $inspectionId)->delete();

            foreach ($results as $result) {
                DB::table('erp_qc_results')->insert([
                    'qc_inspection_id' => $inspectionId, 'param_id' => $result['param_id'] ?? null, 'param_name' => $result['param_name'] ?? null, 'value' => $result['value'] ?? null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $evaluated = [];

        foreach (DB::table('erp_qc_results')->where('qc_inspection_id', $inspectionId)->get() as $row) {
            $param = $row->param_id === null ? null : DB::table('erp_qc_plan_params')->where('id', $row->param_id)->first();
            $value = $row->value === null ? null : (float) $row->value;
            $inTolerance = $param === null || $value === null || (($param->min_value === null || $value >= (float) $param->min_value) && ($param->max_value === null || $value <= (float) $param->max_value));
            DB::table('erp_qc_results')->where('id', $row->id)->update(['in_tolerance' => $inTolerance, 'param_name' => $row->param_name ?? $param?->name, 'updated_at' => now()]);
            $evaluated[] = ['param_name' => $row->param_name ?? $param?->name, 'value' => $value, 'in_tolerance' => $inTolerance];
        }

        return $evaluated;
    }

    private function assertEntityExists(string $type, int $id): void
    {
        $table = $type === 'grn' ? 'erp_grns' : (self::ENTITY_TABLES[$type] ?? null);

        if ($table === null || ! DB::table($table)->where('id', $id)->exists()) {
            throw ValidationException::withMessages(['entity_id' => "The inspected {$type} does not exist."]);
        }
    }

    private function applyToEntity(string $type, int $id, string $decision): void
    {
        if (isset(self::ENTITY_TABLES[$type])) {
            DB::table(self::ENTITY_TABLES[$type])->where('id', $id)->update(['qc_status' => $decision, 'updated_at' => now()]);
        }
    }

    /**
     * True when the latest decided inspection of a GRN is a hold or reject, which blocks acceptance.
     */
    public function grnIsOnHold(int $grnId): bool
    {
        $decision = DB::table('erp_qc_inspections')->where('entity_type', 'grn')->where('entity_id', $grnId)->where('status', 'decided')->orderByDesc('id')->value('decision');

        return in_array($decision, ['hold', 'reject'], true);
    }
}
