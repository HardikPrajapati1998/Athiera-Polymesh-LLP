<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Three-way match of a supplier bill against its purchase order and goods receipt.
 */
class PurchaseBillService
{
    public const RATE_TOLERANCE_PERCENT = 2.0;

    /**
     * Verifies every bill line (quantity within accepted GRN stock not yet billed, rate within tolerance of the PO) and stamps the result.
     *
     * @throws ValidationException when the bill does not match
     */
    public function assertMatched(int $billId): void
    {
        $bill = DB::table('erp_purchase_bills')->where('id', $billId)->first();
        $problems = [];

        if (DB::table('erp_grns')->where('id', $bill->grn_id)->whereIn('status', ['accepted', 'partly_accepted'])->doesntExist()) {
            $problems[] = 'The goods receipt is not accepted yet.';
        }

        foreach (DB::table('erp_purchase_bill_lines')->where('purchase_bill_id', $billId)->get() as $line) {
            $name = DB::table('erp_items')->where('id', $line->item_id)->value('name');
            $accepted = (float) DB::table('erp_grn_lines')->where('grn_id', $bill->grn_id)->where('item_id', $line->item_id)->sum('accepted_kg');
            $billed = (float) DB::table('erp_purchase_bill_lines')
                ->join('erp_purchase_bills', 'erp_purchase_bills.id', '=', 'erp_purchase_bill_lines.purchase_bill_id')
                ->where('erp_purchase_bills.grn_id', $bill->grn_id)->where('erp_purchase_bill_lines.item_id', $line->item_id)
                ->where('erp_purchase_bills.id', '!=', $billId)->whereIn('erp_purchase_bills.status', ['pending_approval', 'approved'])->sum('erp_purchase_bill_lines.qty_kg');

            if ((float) $line->qty_kg + $billed > $accepted + 0.0005) {
                $problems[] = "{$name}: billed ".round((float) $line->qty_kg + $billed, 3)." kg exceeds accepted {$accepted} kg.";
            }

            $poRate = $this->orderRate($bill, (int) $line->item_id);

            if ($poRate !== null && $poRate > 0 && abs((float) $line->rate - $poRate) / $poRate * 100 > self::RATE_TOLERANCE_PERCENT) {
                $problems[] = "{$name}: rate {$line->rate} differs from PO rate {$poRate} by more than ".self::RATE_TOLERANCE_PERCENT.'%.';
            }
        }

        DB::table('erp_purchase_bills')->where('id', $billId)->update([
            'match_status' => $problems === [] ? 'matched' : 'mismatch', 'match_notes' => $problems === [] ? null : implode("\n", $problems), 'updated_at' => now(),
        ]);

        if ($problems !== []) {
            throw ValidationException::withMessages(['match' => $problems]);
        }
    }

    private function orderRate(object $bill, int $itemId): ?float
    {
        if ($bill->purchase_order_id === null) {
            return null;
        }

        $rate = DB::table('erp_po_lines')->where('purchase_order_id', $bill->purchase_order_id)->where('item_id', $itemId)->value('rate');

        return $rate === null ? null : (float) $rate;
    }
}
