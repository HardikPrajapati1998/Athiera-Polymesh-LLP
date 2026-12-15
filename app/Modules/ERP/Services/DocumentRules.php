<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Derived values and cross-field rules for specific document types: line amounts, totals, weights, due dates.
 * The generic ResourceService calls these hooks around every save so API clients cannot bypass them.
 */
class DocumentRules
{
    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>|null  $existing
     * @return array<string, mixed>
     */
    public function prepareHeader(string $key, array $header, ?object $existing): array
    {
        $get = fn (string $name): mixed => array_key_exists($name, $header) ? $header[$name] : ($existing->{$name} ?? null);

        if ($key === 'gate-entries') {
            $net = max(0, round((float) $get('gross_kg') - (float) $get('tare_kg'), 3));
            $header['net_kg'] = $net;
            $header['shortage_flag'] = (float) $get('invoice_weight_kg') > 0 && $net < (float) $get('invoice_weight_kg') * 0.995;
        }

        if ($key === 'quotations' && $existing !== null) {
            $header['revision'] = (int) $existing->revision + 1;
        }

        if ($key === 'purchase-orders' && $existing !== null) {
            $header['version'] = (int) $existing->version + 1;
        }

        if ($key === 'pm-schedules' && $get('next_due_on') === null) {
            $base = $get('last_done_on') ?? now()->toDateString();
            $header['next_due_on'] = now()->parse((string) $base)->addDays((int) $get('frequency_days'))->toDateString();
        }

        if ($key === 'receipts') {
            $this->assertReceiptAllowed((int) $get('party_id'), $get('invoice_id') !== null ? (int) $get('invoice_id') : null, (float) $get('amount'));
        }

        if ($key === 'dispatches') {
            $order = DB::table('erp_sales_orders')->where('id', $get('sales_order_id'))->first();

            if ($order === null || ! in_array($order->status, ['confirmed', 'in_production', 'partly_dispatched'], true)) {
                throw ValidationException::withMessages(['sales_order_id' => 'Dispatch can only be planned against a confirmed sales order.']);
            }

            if ((int) $order->party_id !== (int) $get('party_id')) {
                throw ValidationException::withMessages(['party_id' => 'The customer must match the sales order.']);
            }
        }

        return $header;
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function prepareLine(string $key, array $line): array
    {
        if (in_array($key, ['quotations', 'sales-orders'], true)) {
            $weightG = (float) DB::table('erp_bag_specs')->where('id', $line['bag_spec_id'])->value('bag_weight_g');
            $bags = (int) $line['qty_bags'];
            $line['qty_kg'] = isset($line['qty_kg']) && (float) $line['qty_kg'] > 0 ? (float) $line['qty_kg'] : round($bags * $weightG / 1000, 3);
        }

        if ($key === 'sales-orders') {
            $line['rate_basis'] ??= 'bag';
            $line['amount'] = round(($line['rate_basis'] === 'kg' ? (float) $line['qty_kg'] : (int) $line['qty_bags']) * (float) $line['rate'], 2);
        }

        if ($key === 'purchase-bills') {
            $line['amount'] = round((float) $line['qty_kg'] * (float) $line['rate'] * (1 + (float) ($line['tax_rate'] ?? 0) / 100), 2);
        }

        if ($key === 'quotations') {
            $bags = max(1, (int) $line['qty_bags']);
            $kg = (float) $line['qty_kg'];
            $perBag = (float) ($line['rate_per_bag'] ?? 0);
            $perKg = (float) ($line['rate_per_kg'] ?? 0);
            $perBag = $perBag > 0 ? $perBag : ($kg > 0 ? round($perKg * $kg / $bags, 4) : 0);
            $line['rate_per_bag'] = $perBag;
            $line['rate_per_kg'] = $perKg > 0 ? $perKg : ($kg > 0 ? round($perBag * $bags / $kg, 4) : 0);
            $line['amount'] = round($perBag * $bags, 2);
        }

        if ($key === 'qc-inspections') {
            $line['param_name'] ??= $line['param_id'] ? DB::table('erp_qc_plan_params')->where('id', $line['param_id'])->value('name') : null;
        }

        return $line;
    }

    public function afterSave(string $key, int $id): void
    {
        match ($key) {
            'quotations' => DB::table('erp_quotations')->where('id', $id)->update(['total_amount' => DB::table('erp_quotation_lines')->where('quotation_id', $id)->sum('amount')]),
            'sales-orders' => DB::table('erp_sales_orders')->where('id', $id)->update(['total_amount' => DB::table('erp_sales_order_lines')->where('sales_order_id', $id)->sum('amount')]),
            'purchase-orders' => $this->totalPurchaseOrder($id),
            'purchase-bills' => DB::table('erp_purchase_bills')->where('id', $id)->update(['total_amount' => DB::table('erp_purchase_bill_lines')->where('purchase_bill_id', $id)->sum('amount'), 'match_status' => 'pending']),
            default => null,
        };
    }

    private function totalPurchaseOrder(int $id): void
    {
        $total = DB::table('erp_po_lines')->where('purchase_order_id', $id)->selectRaw('COALESCE(SUM(qty * rate * (1 + tax_rate / 100.0)), 0) as total')->value('total');
        $freight = (float) DB::table('erp_purchase_orders')->where('id', $id)->value('freight_amount');

        DB::table('erp_purchase_orders')->where('id', $id)->update(['total_amount' => round((float) $total + $freight, 2)]);
    }

    private function assertReceiptAllowed(int $partyId, ?int $invoiceId, float $amount): void
    {
        if ($invoiceId === null) {
            return;
        }

        $invoice = DB::table('erp_invoices')->where('id', $invoiceId)->first();

        if ($invoice === null || (int) $invoice->party_id !== $partyId) {
            throw ValidationException::withMessages(['invoice_id' => 'The invoice must belong to the selected customer.']);
        }

        if ($invoice->status === 'cancelled') {
            throw ValidationException::withMessages(['invoice_id' => 'A cancelled invoice cannot receive payment.']);
        }

        if ($amount > round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2) + 0.005) {
            throw ValidationException::withMessages(['amount' => 'The receipt exceeds the outstanding amount of the invoice.']);
        }
    }
}
