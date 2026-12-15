<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Goods receipt: stock is posted only when the GRN is accepted (the posting point); purchase order balances follow the accepted quantity.
 */
class GrnService
{
    public function __construct(private StockService $stock, private AuditLogger $audit, private QualityService $quality) {}

    public function submit(int $id, User $actor): void
    {
        $grn = $this->find($id);

        if ($grn->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft GRN can be sent for QC.']);
        }

        if (! DB::table('erp_grn_lines')->where('grn_id', $id)->exists()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line before sending for QC.']);
        }

        DB::table('erp_grns')->where('id', $id)->update(['status' => 'qc_pending', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->record($actor, 'erp.grns.submitted', null, [], ['status' => 'qc_pending'], ['id' => $id]);
    }

    /**
     * @param  array<int, float|int|string>  $accepted  accepted kg keyed by GRN line id; missing lines are accepted in full
     */
    public function accept(int $id, array $accepted, User $actor): void
    {
        DB::transaction(function () use ($id, $accepted, $actor): void {
            $grn = $this->find($id);

            if (! in_array($grn->status, ['draft', 'qc_pending'], true)) {
                throw ValidationException::withMessages(['status' => "A GRN in status '{$grn->status}' cannot be accepted."]);
            }

            if ($this->quality->grnIsOnHold($id)) {
                throw ValidationException::withMessages(['status' => 'The latest QC inspection holds or rejects this GRN; clear it with a passing inspection first.']);
            }

            $lines = DB::table('erp_grn_lines')->where('grn_id', $id)->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'The GRN has no lines.']);
            }

            if ($grn->purchase_order_id !== null) {
                $poStatus = DB::table('erp_purchase_orders')->where('id', $grn->purchase_order_id)->value('status');

                if (! in_array($poStatus, ['approved', 'partly_received'], true)) {
                    throw ValidationException::withMessages(['purchase_order_id' => 'The purchase order must be approved before goods are received against it.']);
                }
            }

            $acceptedTotal = 0.0;
            $receivedTotal = 0.0;

            foreach ($lines as $line) {
                $kg = round((float) ($accepted[$line->id] ?? $line->qty_kg), 3);

                if ($kg < 0 || $kg > (float) $line->qty_kg + 0.0005) {
                    throw ValidationException::withMessages(['accepted' => "Accepted quantity for lot {$line->lot_no} must be between 0 and {$line->qty_kg} kg."]);
                }

                $receivedTotal += (float) $line->qty_kg;
                $acceptedTotal += $kg;
                $lotId = null;

                if ($kg > 0) {
                    $rate = (float) $line->rate > 0 ? (float) $line->rate : $this->stock->valuationRate($line->item_id);
                    $lotId = $this->stock->lot($line->item_id, $line->lot_no, 'grn', $id, $kg, (float) ($line->bag_count ?? 0), $rate, 'pass');
                    $this->stock->post([
                        'item_id' => $line->item_id, 'lot_id' => $lotId, 'store_id' => $grn->store_id ?? $this->stock->storeIdForItem($line->item_id), 'plant_id' => $grn->plant_id,
                        'txn_type' => 'grn', 'txn_id' => $id, 'kg_in' => $kg, 'pcs_in' => $line->bag_count ?? 0, 'rate' => $rate, 'remarks' => "GRN {$grn->grn_no}",
                    ]);
                    $this->stock->barcode('lot', $lotId, 'LOT-'.$lotId);
                }

                DB::table('erp_grn_lines')->where('id', $line->id)->update(['accepted_kg' => $kg, 'qc_status' => $kg <= 0 ? 'reject' : 'pass', 'lot_id' => $lotId, 'updated_at' => now()]);

                if ($line->po_line_id !== null && $kg > 0) {
                    DB::table('erp_po_lines')->where('id', $line->po_line_id)->increment('received_qty', $kg);
                }
            }

            $status = $acceptedTotal <= 0 ? 'rejected' : ($acceptedTotal + 0.0005 >= $receivedTotal ? 'accepted' : 'partly_accepted');
            DB::table('erp_grns')->where('id', $id)->update(['status' => $status, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            if ($grn->purchase_order_id !== null) {
                $this->refreshPurchaseOrder((int) $grn->purchase_order_id);
            }

            if ($grn->gate_entry_id !== null) {
                DB::table('erp_gate_entries')->where('id', $grn->gate_entry_id)->update(['status' => 'received', 'updated_at' => now()]);
            }

            $this->audit->record($actor, 'erp.grns.accepted', null, ['status' => $grn->status], ['status' => $status, 'accepted_kg' => $acceptedTotal], ['id' => $id]);
        });
    }

    /**
     * Cancels a GRN, reversing its stock when it had been accepted.
     */
    public function cancel(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            $grn = $this->find($id);

            if ($grn->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => 'The GRN is already cancelled.']);
            }

            if (in_array($grn->status, ['accepted', 'partly_accepted'], true)) {
                $this->stock->reverse('grn', $id, "Cancelled GRN {$grn->grn_no}");

                foreach (DB::table('erp_grn_lines')->where('grn_id', $id)->get() as $line) {
                    if ($line->po_line_id !== null && (float) $line->accepted_kg > 0) {
                        DB::table('erp_po_lines')->where('id', $line->po_line_id)->decrement('received_qty', (float) $line->accepted_kg);
                    }

                    if ($line->lot_id !== null) {
                        DB::table('erp_lots')->where('id', $line->lot_id)->update(['qty_kg' => DB::raw('qty_kg - '.(float) $line->accepted_kg), 'qc_status' => 'reject', 'updated_at' => now()]);
                    }
                }

                if ($grn->purchase_order_id !== null) {
                    $this->refreshPurchaseOrder((int) $grn->purchase_order_id);
                }
            }

            DB::table('erp_grns')->where('id', $id)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.grns.cancelled', null, ['status' => $grn->status], ['status' => 'cancelled'], ['id' => $id]);
        });
    }

    private function refreshPurchaseOrder(int $purchaseOrderId): void
    {
        $lines = DB::table('erp_po_lines')->where('purchase_order_id', $purchaseOrderId)->get();
        $status = DB::table('erp_purchase_orders')->where('id', $purchaseOrderId)->value('status');

        if (! in_array($status, ['approved', 'partly_received', 'received'], true)) {
            return;
        }

        $received = $lines->every(fn (object $line): bool => (float) $line->received_qty + 0.0005 >= (float) $line->qty);
        $any = $lines->contains(fn (object $line): bool => (float) $line->received_qty > 0);

        DB::table('erp_purchase_orders')->where('id', $purchaseOrderId)->update(['status' => $received ? 'received' : ($any ? 'partly_received' : 'approved'), 'updated_at' => now()]);
    }

    private function find(int $id): object
    {
        return DB::table('erp_grns')->where('id', $id)->lockForUpdate()->first() ?? throw new NotFoundHttpException('GRN not found.');
    }
}
