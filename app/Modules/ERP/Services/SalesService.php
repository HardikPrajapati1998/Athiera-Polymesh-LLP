<?php

namespace App\Modules\ERP\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Order-to-cash workflow: credit-checked order confirmation, bale-scan loading, dispatch invoicing and e-invoice capture.
 * Stock leaves finished goods when the dispatch is invoiced (the posting point).
 */
class SalesService
{
    public function __construct(private StockService $stock, private DocumentNumberService $numbers, private AuditLogger $audit) {}

    /**
     * Confirms a sales order after the credit check; orders over the customer's limit or with stale overdue invoices go on credit hold.
     *
     * @return array{status: string, reasons: list<string>}
     */
    public function confirm(int $id, User $actor): array
    {
        return DB::transaction(function () use ($id, $actor): array {
            $order = $this->order($id);

            if (! in_array($order->status, ['draft', 'credit_hold'], true)) {
                throw ValidationException::withMessages(['status' => "A sales order in status '{$order->status}' cannot be confirmed."]);
            }

            if (! DB::table('erp_sales_order_lines')->where('sales_order_id', $id)->exists()) {
                throw ValidationException::withMessages(['lines' => 'The order has no lines.']);
            }

            $reasons = $order->credit_override ? [] : $this->creditIssues($order);
            $status = $reasons === [] ? 'confirmed' : 'credit_hold';
            DB::table('erp_sales_orders')->where('id', $id)->update(['status' => $status, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.sales-orders.confirm', null, ['status' => $order->status], ['status' => $status, 'reasons' => $reasons], ['id' => $id]);

            return ['status' => $status, 'reasons' => $reasons];
        });
    }

    public function overrideCredit(int $id, User $actor): void
    {
        $order = $this->order($id);

        if ($order->status !== 'credit_hold') {
            throw ValidationException::withMessages(['status' => 'Only an order on credit hold can be overridden.']);
        }

        DB::table('erp_sales_orders')->where('id', $id)->update(['status' => 'confirmed', 'credit_override' => true, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->record($actor, 'erp.sales-orders.credit-override', null, ['status' => 'credit_hold'], ['status' => 'confirmed'], ['id' => $id]);
    }

    /**
     * Scans a bale onto a dispatch; bales of other orders, held bales and over-loading are blocked.
     *
     * @return array<string, mixed>
     */
    public function loadBale(int $dispatchId, string $code, User $actor): array
    {
        return DB::transaction(function () use ($dispatchId, $code, $actor): array {
            $dispatch = $this->dispatch($dispatchId);

            if (! in_array($dispatch->status, ['planned', 'loading'], true)) {
                throw ValidationException::withMessages(['status' => "Bales cannot be loaded onto a dispatch in status '{$dispatch->status}'."]);
            }

            $baleId = DB::table('erp_bales')->where('bale_no', $code)->value('id') ?? DB::table('erp_barcodes')->where('code', $code)->where('entity_type', 'bale')->value('entity_id');
            $bale = $baleId === null ? null : DB::table('erp_bales')->where('id', $baleId)->first();

            if ($bale === null) {
                throw ValidationException::withMessages(['code' => "No bale found for '{$code}'."]);
            }

            if ($bale->status !== 'in_stock') {
                throw ValidationException::withMessages(['code' => "Bale {$bale->bale_no} is {$bale->status} and cannot be loaded."]);
            }

            if ($bale->qc_status !== 'pass') {
                throw ValidationException::withMessages(['code' => "Bale {$bale->bale_no} is on QC {$bale->qc_status}; dispatch is held."]);
            }

            $line = $this->lineForBale($dispatch, $bale);
            $loaded = (int) DB::table('erp_bales')->where('sales_order_line_id', $line->id)->where('status', 'loaded')->sum('bag_count');

            if ($loaded + (int) $bale->bag_count + (int) $line->dispatched_bags > (int) floor((int) $line->qty_bags * (1 + config('erp.loading_tolerance')))) {
                throw ValidationException::withMessages(['code' => "Loading bale {$bale->bale_no} would exceed the ordered quantity of {$line->qty_bags} bags."]);
            }

            DB::table('erp_bales')->where('id', $bale->id)->update(['dispatch_id' => $dispatchId, 'status' => 'loaded', 'sales_order_line_id' => $line->id, 'updated_at' => now()]);
            DB::table('erp_dispatches')->where('id', $dispatchId)->update(['status' => 'loading', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            return ['bale_id' => $bale->id, 'bale_no' => $bale->bale_no, 'bag_count' => $bale->bag_count, 'sales_order_line_id' => $line->id];
        });
    }

    public function unloadBale(int $dispatchId, int $baleId, User $actor): void
    {
        $dispatch = $this->dispatch($dispatchId);

        if (! in_array($dispatch->status, ['planned', 'loading', 'loaded'], true)) {
            throw ValidationException::withMessages(['status' => 'Bales can only be removed before invoicing.']);
        }

        $updated = DB::table('erp_bales')->where('id', $baleId)->where('dispatch_id', $dispatchId)->where('status', 'loaded')->update(['dispatch_id' => null, 'status' => 'in_stock', 'updated_at' => now()]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['bale_id' => 'The bale is not loaded on this dispatch.']);
        }
    }

    /**
     * Invoices a loaded dispatch: creates the GST invoice from the loaded bales, posts stock out and updates order balances.
     *
     * @return int invoice id
     */
    public function invoiceDispatch(int $dispatchId, User $actor): int
    {
        return DB::transaction(function () use ($dispatchId, $actor): int {
            $dispatch = $this->dispatch($dispatchId);

            if ($dispatch->status !== 'loaded') {
                throw ValidationException::withMessages(['status' => 'Mark the dispatch as loaded before invoicing.']);
            }

            $bales = DB::table('erp_bales')->where('dispatch_id', $dispatchId)->where('status', 'loaded')->get();

            if ($bales->isEmpty()) {
                throw ValidationException::withMessages(['bales' => 'No bales are loaded on this dispatch.']);
            }

            if ($bales->contains(fn (object $bale): bool => $bale->qc_status !== 'pass')) {
                throw ValidationException::withMessages(['bales' => 'A loaded bale is on QC hold; dispatch cannot be invoiced.']);
            }

            $party = DB::table('erp_parties')->where('id', $dispatch->party_id)->first();
            $intraState = $party->state_code === null || $party->state_code === config('erp.company_state_code');
            $invoiceNo = $this->numbers->next('INV', $dispatch->plant_id);
            $invoiceId = (int) DB::table('erp_invoices')->insertGetId([
                'invoice_no' => $invoiceNo, 'party_id' => $dispatch->party_id, 'sales_order_id' => $dispatch->sales_order_id, 'dispatch_id' => $dispatchId, 'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays((int) $party->credit_days)->toDateString(), 'place_of_supply' => $party->state_code ?? config('erp.company_state_code'), 'status' => 'draft',
                'plant_id' => $dispatch->plant_id, 'company_id' => $dispatch->company_id, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $taxable = 0.0;
            $tax = 0.0;

            foreach ($bales->groupBy('sales_order_line_id') as $lineId => $lineBales) {
                $line = DB::table('erp_sales_order_lines')->where('id', $lineId)->first();
                $bags = (int) $lineBales->sum('bag_count');
                $kg = round((float) $lineBales->sum('net_kg'), 3);
                $value = round(($line->rate_basis === 'kg' ? $kg : $bags) * (float) $line->rate, 2);
                $itemId = $this->stock->bagItemId($line->bag_spec_id);
                $gst = (float) (DB::table('erp_items')->where('id', $itemId)->value('gst_rate') ?: config('erp.default_gst_rate'));
                $spec = DB::table('erp_bag_specs')->where('id', $line->bag_spec_id)->first(['spec_code', 'version']);

                DB::table('erp_invoice_lines')->insert([
                    'invoice_id' => $invoiceId, 'sales_order_line_id' => $lineId, 'bag_spec_id' => $line->bag_spec_id, 'description' => "Leno bags {$spec->spec_code} v{$spec->version}",
                    'hsn_code' => DB::table('erp_items')->where('id', $itemId)->value('hsn_code') ?? '630533', 'qty_bags' => $bags, 'qty_kg' => $kg, 'rate' => $line->rate, 'rate_basis' => $line->rate_basis,
                    'taxable_value' => $value, 'gst_rate' => $gst, 'created_at' => now(), 'updated_at' => now(),
                ]);

                $taxable += $value;
                $tax += round($value * $gst / 100, 2);
                DB::table('erp_sales_order_lines')->where('id', $lineId)->increment('dispatched_bags', $bags);
            }

            foreach ($bales as $bale) {
                $this->stock->post([
                    'item_id' => $bale->item_id ?? $this->stock->bagItemId($bale->bag_spec_id), 'store_id' => $this->stock->storeIdOfType('finished_goods'), 'plant_id' => $dispatch->plant_id,
                    'txn_type' => 'dispatch', 'txn_id' => $dispatchId, 'kg_out' => $bale->net_kg, 'pcs_out' => $bale->bag_count, 'remarks' => "Invoice {$invoiceNo}, bale {$bale->bale_no}",
                ]);
            }

            DB::table('erp_bales')->where('dispatch_id', $dispatchId)->where('status', 'loaded')->update(['status' => 'dispatched', 'updated_at' => now()]);

            $cgst = $intraState ? round($tax / 2, 2) : 0;
            DB::table('erp_invoices')->where('id', $invoiceId)->update([
                'taxable_value' => round($taxable, 2), 'cgst' => $cgst, 'sgst' => $intraState ? round($tax - $cgst, 2) : 0, 'igst' => $intraState ? 0 : round($tax, 2), 'total_amount' => round($taxable + $tax, 2),
            ]);
            DB::table('erp_dispatches')->where('id', $dispatchId)->update(['status' => 'invoiced', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->refreshOrderStatus((int) $dispatch->sales_order_id);
            $this->audit->record($actor, 'erp.dispatches.invoiced', null, ['status' => 'loaded'], ['status' => 'invoiced', 'invoice_id' => $invoiceId], ['id' => $dispatchId]);

            return $invoiceId;
        });
    }

    public function deliver(int $dispatchId, ?string $remarks, User $actor): void
    {
        $dispatch = $this->dispatch($dispatchId);

        if ($dispatch->status !== 'invoiced') {
            throw ValidationException::withMessages(['status' => 'Only an invoiced dispatch can be marked delivered.']);
        }

        DB::table('erp_dispatches')->where('id', $dispatchId)->update(['status' => 'delivered', 'delivered_at' => now(), 'pod_remarks' => $remarks ?? $dispatch->pod_remarks, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->record($actor, 'erp.dispatches.delivered', null, ['status' => 'invoiced'], ['status' => 'delivered'], ['id' => $dispatchId]);
    }

    /**
     * Records the IRN returned by the e-invoice portal (via GSP) against a draft invoice; the sales and GST ledgers are posted at this point.
     *
     * @param  array{irn: string, ack_no?: string|null, qr_code?: string|null}  $data
     */
    public function recordEinvoice(int $invoiceId, array $data, User $actor): void
    {
        $invoice = DB::table('erp_invoices')->where('id', $invoiceId)->first() ?? throw new NotFoundHttpException('Invoice not found.');

        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'An IRN can only be recorded on a draft invoice.']);
        }

        DB::table('erp_invoices')->where('id', $invoiceId)->update(['irn' => $data['irn'], 'ack_no' => $data['ack_no'] ?? null, 'qr_code' => $data['qr_code'] ?? null, 'einvoiced_at' => now(), 'status' => 'einvoiced', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->record($actor, 'erp.invoices.einvoiced', null, ['status' => 'draft'], ['status' => 'einvoiced', 'irn' => $data['irn']], ['id' => $invoiceId]);
    }

    /**
     * Cancels an unpaid invoice: stock returns to finished goods, bales go back on the dispatch and order balances are restored.
     */
    public function cancelInvoice(int $invoiceId, User $actor): void
    {
        DB::transaction(function () use ($invoiceId, $actor): void {
            $invoice = DB::table('erp_invoices')->where('id', $invoiceId)->first() ?? throw new NotFoundHttpException('Invoice not found.');

            if ($invoice->status === 'cancelled') {
                throw ValidationException::withMessages(['status' => 'The invoice is already cancelled.']);
            }

            if ($invoice->irn !== null && $invoice->einvoiced_at !== null && now()->parse($invoice->einvoiced_at)->diffInHours(now()) >= 24) {
                throw ValidationException::withMessages(['status' => 'The IRN is more than 24 hours old and can no longer be cancelled; issue a credit note instead.']);
            }

            if ((float) $invoice->paid_amount > 0) {
                throw ValidationException::withMessages(['status' => 'Cancel or reverse the receipts against this invoice first.']);
            }

            if ($invoice->dispatch_id !== null) {
                $this->stock->reverse('dispatch', (int) $invoice->dispatch_id, "Cancelled invoice {$invoice->invoice_no}");
                DB::table('erp_bales')->where('dispatch_id', $invoice->dispatch_id)->where('status', 'dispatched')->update(['status' => 'loaded', 'updated_at' => now()]);

                foreach (DB::table('erp_invoice_lines')->where('invoice_id', $invoiceId)->get() as $line) {
                    DB::table('erp_sales_order_lines')->where('id', $line->sales_order_line_id)->decrement('dispatched_bags', $line->qty_bags);
                }

                DB::table('erp_dispatches')->where('id', $invoice->dispatch_id)->update(['status' => 'loaded', 'updated_at' => now()]);
                $this->refreshOrderStatus((int) $invoice->sales_order_id);
            }

            DB::table('erp_invoices')->where('id', $invoiceId)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.invoices.cancelled', null, ['status' => $invoice->status], ['status' => 'cancelled'], ['id' => $invoiceId]);
        });
    }

    /**
     * Cancels a dispatch that has not been invoiced; loaded bales return to stock.
     */
    public function cancelDispatch(int $dispatchId, User $actor): void
    {
        DB::transaction(function () use ($dispatchId, $actor): void {
            $dispatch = $this->dispatch($dispatchId);

            if (! in_array($dispatch->status, ['planned', 'loading', 'loaded'], true)) {
                throw ValidationException::withMessages(['status' => 'An invoiced dispatch must be handled by cancelling its invoice.']);
            }

            DB::table('erp_bales')->where('dispatch_id', $dispatchId)->where('status', 'loaded')->update(['dispatch_id' => null, 'status' => 'in_stock', 'updated_at' => now()]);
            DB::table('erp_dispatches')->where('id', $dispatchId)->update(['status' => 'cancelled', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->record($actor, 'erp.dispatches.cancelled', null, ['status' => $dispatch->status], ['status' => 'cancelled'], ['id' => $dispatchId]);
        });
    }

    /**
     * Receivables ageing buckets per customer (0-30, 31-60, 61-90, 90+ days past invoice date).
     *
     * @return list<array<string, mixed>>
     */
    public function receivablesAgeing(): array
    {
        $rows = [];

        foreach (DB::table('erp_invoices')->join('erp_parties', 'erp_parties.id', '=', 'erp_invoices.party_id')->whereIn('erp_invoices.status', ['draft', 'einvoiced', 'partly_paid'])
            ->get(['erp_invoices.*', 'erp_parties.name as party_name']) as $invoice) {
            $outstanding = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);

            if ($outstanding <= 0) {
                continue;
            }

            $days = (int) now()->parse($invoice->invoice_date)->diffInDays(now(), true);
            $bucket = $days <= 30 ? 'd0_30' : ($days <= 60 ? 'd31_60' : ($days <= 90 ? 'd61_90' : 'd90_plus'));
            $rows[$invoice->party_id] ??= ['party_id' => $invoice->party_id, 'party_name' => $invoice->party_name, 'd0_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0, 'total' => 0.0];
            $rows[$invoice->party_id][$bucket] = round($rows[$invoice->party_id][$bucket] + $outstanding, 2);
            $rows[$invoice->party_id]['total'] = round($rows[$invoice->party_id]['total'] + $outstanding, 2);
        }

        return array_values($rows);
    }

    /**
     * @return list<string>
     */
    private function creditIssues(object $order): array
    {
        $party = DB::table('erp_parties')->where('id', $order->party_id)->first();
        $reasons = [];
        $outstanding = (float) DB::table('erp_invoices')->where('party_id', $order->party_id)->whereIn('status', ['draft', 'einvoiced', 'partly_paid'])->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as due')->value('due');

        if ((float) $party->credit_limit > 0 && $outstanding + (float) $order->total_amount > (float) $party->credit_limit) {
            $reasons[] = sprintf('Credit limit %.2f exceeded: outstanding %.2f + this order %.2f.', $party->credit_limit, $outstanding, $order->total_amount);
        }

        $overdue = DB::table('erp_invoices')->where('party_id', $order->party_id)->whereIn('status', ['draft', 'einvoiced', 'partly_paid'])->whereRaw('total_amount > paid_amount')
            ->whereDate('due_date', '<', now()->subDays(config('erp.max_overdue_days'))->toDateString())->exists();

        if ($overdue) {
            $reasons[] = 'An invoice is overdue by more than '.config('erp.max_overdue_days').' days.';
        }

        return $reasons;
    }

    private function lineForBale(object $dispatch, object $bale): object
    {
        $lines = DB::table('erp_sales_order_lines')->where('sales_order_id', $dispatch->sales_order_id)->get();

        if ($bale->sales_order_line_id !== null) {
            $line = $lines->firstWhere('id', $bale->sales_order_line_id);

            if ($line === null) {
                throw ValidationException::withMessages(['code' => "Bale {$bale->bale_no} is allocated to a different sales order."]);
            }

            return $line;
        }

        return $lines->firstWhere('bag_spec_id', $bale->bag_spec_id)
            ?? throw ValidationException::withMessages(['code' => "Bale {$bale->bale_no} does not match any line of this sales order."]);
    }

    private function refreshOrderStatus(int $salesOrderId): void
    {
        $lines = DB::table('erp_sales_order_lines')->where('sales_order_id', $salesOrderId)->get();
        $order = DB::table('erp_sales_orders')->where('id', $salesOrderId)->first();

        if (in_array($order->status, ['cancelled', 'closed_short', 'draft', 'credit_hold'], true)) {
            return;
        }

        $complete = $lines->every(fn (object $line): bool => (int) $line->dispatched_bags >= (int) $line->qty_bags);
        $any = $lines->contains(fn (object $line): bool => (int) $line->dispatched_bags > 0);
        $status = $complete ? 'completed' : ($any ? 'partly_dispatched' : (DB::table('erp_work_orders')->whereIn('sales_order_line_id', $lines->pluck('id'))->whereIn('status', ['in_progress', 'completed'])->exists() ? 'in_production' : 'confirmed'));

        DB::table('erp_sales_orders')->where('id', $salesOrderId)->update(['status' => $status, 'updated_at' => now()]);
    }

    private function order(int $id): object
    {
        return DB::table('erp_sales_orders')->where('id', $id)->first() ?? throw new NotFoundHttpException('Sales order not found.');
    }

    private function dispatch(int $id): object
    {
        return DB::table('erp_dispatches')->where('id', $id)->first() ?? throw new NotFoundHttpException('Dispatch not found.');
    }
}
