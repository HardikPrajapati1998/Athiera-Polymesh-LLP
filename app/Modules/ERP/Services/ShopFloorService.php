<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Scrap reprocessing (closing the recycling loop by weight) and maintenance completion actions.
 */
class ShopFloorService
{
    public function __construct(private StockService $stock, private AuditLogger $audit) {}

    /**
     * Completes a reprocessing job: scrap leaves the scrap store and reprocessed granules enter the raw material store as a new lot.
     */
    public function completeReprocess(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            $job = DB::table('erp_reprocess_jobs')->where('id', $id)->first() ?? throw new NotFoundHttpException('Reprocess job not found.');

            if ($job->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft job can be completed.']);
            }

            $inputs = DB::table('erp_reprocess_inputs')->where('reprocess_job_id', $id)->get();
            $inputKg = round((float) $inputs->sum('qty_kg'), 3);
            $outputKg = round((float) $job->output_kg, 3);

            if ($inputs->isEmpty() || $inputKg <= 0) {
                throw ValidationException::withMessages(['lines' => 'Add the scrap issued to reprocessing.']);
            }

            if ($outputKg > $inputKg + 0.0005) {
                throw ValidationException::withMessages(['output_kg' => 'Reprocessed output cannot exceed the scrap issued.']);
            }

            $base = ['txn_type' => 'reprocess', 'txn_id' => $id, 'plant_id' => $job->plant_id];
            $scrapStore = $this->stock->storeIdOfType('scrap');
            $value = 0.0;

            foreach ($inputs as $input) {
                $rate = $this->stock->valuationRate($input->item_id);
                $value += $rate * (float) $input->qty_kg;
                $this->stock->post($base + ['item_id' => $input->item_id, 'store_id' => $scrapStore, 'kg_out' => $input->qty_kg, 'rate' => $rate, 'remarks' => "Issued to {$job->job_no}"]);
            }

            $rate = $outputKg > 0 ? round($value / $outputKg, 4) : 0;
            $lotId = $this->stock->lot($job->output_item_id, $job->job_no, 'reprocess', $id, $outputKg, 0, $rate, 'pass');
            $this->stock->post($base + ['item_id' => $job->output_item_id, 'lot_id' => $lotId, 'store_id' => $this->stock->storeIdOfType('raw_material'), 'kg_in' => $outputKg, 'rate' => $rate, 'remarks' => "Reprocessed {$job->job_no}"]);
            $this->stock->barcode('lot', $lotId, 'LOT-'.$lotId);

            DB::table('erp_reprocess_jobs')->where('id', $id)->update([
                'status' => 'completed', 'input_kg' => $inputKg, 'loss_kg' => round($inputKg - $outputKg, 3), 'output_lot_id' => $lotId, 'updated_by' => $actor->getKey(), 'updated_at' => now(),
            ]);
            $this->audit->record($actor, 'erp.reprocess-jobs.completed', null, [], ['input_kg' => $inputKg, 'output_kg' => $outputKg], ['id' => $id]);
        });
    }

    public function cancelReprocess(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            $job = DB::table('erp_reprocess_jobs')->where('id', $id)->first() ?? throw new NotFoundHttpException('Reprocess job not found.');

            if ($job->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => 'The job is already cancelled.']);
            }

            if ($job->status === 'completed') {
                $this->stock->reverse('reprocess', $id, "Cancelled {$job->job_no}");
                DB::table('erp_lots')->where('id', $job->output_lot_id)->update(['qty_kg' => 0, 'qc_status' => 'reject', 'updated_at' => now()]);
            }

            DB::table('erp_reprocess_jobs')->where('id', $id)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.reprocess-jobs.cancelled', null, ['status' => $job->status], ['status' => 'cancelled'], ['id' => $id]);
        });
    }

    /**
     * Records a preventive maintenance task as done and schedules the next occurrence.
     */
    public function completePm(int $id, User $actor): void
    {
        $pm = DB::table('erp_pm_schedules')->where('id', $id)->first() ?? throw new NotFoundHttpException('PM schedule not found.');

        if ($pm->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'The schedule is not active.']);
        }

        DB::table('erp_pm_schedules')->where('id', $id)->update([
            'last_done_on' => now()->toDateString(), 'next_due_on' => now()->addDays((int) $pm->frequency_days)->toDateString(), 'updated_by' => $actor->getKey(), 'updated_at' => now(),
        ]);
        $this->audit->record($actor, 'erp.pm-schedules.completed', null, [], ['machine_id' => $pm->machine_id], ['id' => $id]);
    }

    /**
     * Closes a breakdown with its root cause; the stoppage is booked into machine downtime.
     */
    public function closeBreakdown(int $id, ?string $rootCause, ?int $downtimeMinutes, User $actor): void
    {
        DB::transaction(function () use ($id, $rootCause, $downtimeMinutes, $actor): void {
            $breakdown = DB::table('erp_breakdowns')->where('id', $id)->first() ?? throw new NotFoundHttpException('Breakdown not found.');

            if (! in_array($breakdown->status, ['open', 'assigned'], true)) {
                throw ValidationException::withMessages(['status' => 'The breakdown is already closed or cancelled.']);
            }

            $cause = $rootCause ?? $breakdown->root_cause;

            if (blank($cause)) {
                throw ValidationException::withMessages(['root_cause' => 'Record the root cause before closing.']);
            }

            $closedAt = now();
            $minutes = $downtimeMinutes ?? (int) max(0, now()->parse($breakdown->reported_at)->diffInMinutes($closedAt, true));

            DB::table('erp_breakdowns')->where('id', $id)->update(['status' => 'closed', 'closed_at' => $closedAt, 'root_cause' => $cause, 'downtime_minutes' => $minutes, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::table('erp_downtime_entries')->insert([
                'machine_id' => $breakdown->machine_id, 'entry_date' => $closedAt->toDateString(), 'minutes' => $minutes, 'remarks' => "Breakdown {$breakdown->breakdown_no}", 'status' => 'logged',
                'plant_id' => $breakdown->plant_id, 'company_id' => $breakdown->company_id, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record($actor, 'erp.breakdowns.closed', null, [], ['downtime_minutes' => $minutes], ['id' => $id]);
        });
    }
}
