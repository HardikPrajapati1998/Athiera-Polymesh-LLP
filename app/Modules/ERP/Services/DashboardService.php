<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Facades\DB;

/**
 * Role-neutral KPI snapshot for the ERP dashboard; each figure is computed from posted documents only.
 */
class DashboardService
{
    public function __construct(private StockService $stock) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $sales = fn (string $from) => (float) DB::table('erp_invoices')->where('status', '!=', 'cancelled')->whereDate('invoice_date', '>=', $from)->sum('taxable_value');
        $openOrders = DB::table('erp_sales_orders')->whereIn('status', ['confirmed', 'in_production', 'partly_dispatched']);
        $production = DB::table('erp_production_entries')->join('erp_work_orders', 'erp_work_orders.id', '=', 'erp_production_entries.work_order_id')->where('erp_production_entries.status', 'verified');
        $monthInput = (float) (clone $production)->whereDate('entry_date', '>=', $monthStart)->sum('input_kg');
        $monthWaste = (float) (clone $production)->whereDate('entry_date', '>=', $monthStart)->sum('wastage_kg');
        $outstanding = DB::table('erp_invoices')->whereIn('status', ['draft', 'einvoiced', 'partly_paid']);
        $stock = $this->stock->summary();

        return [
            'sales' => ['today' => $sales($today), 'month' => $sales($monthStart)],
            'orders' => ['open' => (clone $openOrders)->count(), 'open_value' => (float) (clone $openOrders)->sum('total_amount'), 'on_credit_hold' => DB::table('erp_sales_orders')->where('status', 'credit_hold')->count()],
            'production_today_kg' => (clone $production)->whereDate('entry_date', $today)->groupBy('stage')->selectRaw('stage, SUM(output_kg) as kg')->pluck('kg', 'stage')->map(fn ($kg): float => round((float) $kg, 3))->all(),
            'production_last_7_days' => (clone $production)->whereDate('entry_date', '>=', now()->subDays(6)->toDateString())->groupBy('entry_date', 'stage')
                ->selectRaw('entry_date, stage, SUM(output_kg) as kg')->orderBy('entry_date')->get()->map(fn (object $row): array => ['date' => $row->entry_date, 'stage' => $row->stage, 'kg' => round((float) $row->kg, 3)])->all(),
            'wastage_percent_month' => $monthInput > 0 ? round($monthWaste / $monthInput * 100, 2) : 0.0,
            'dispatch_pending' => DB::table('erp_dispatches')->whereIn('status', ['planned', 'loading', 'loaded'])->count(),
            'receivables' => [
                'outstanding' => round((float) (clone $outstanding)->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as due')->value('due'), 2),
                'overdue' => round((float) (clone $outstanding)->whereDate('due_date', '<', $today)->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as due')->value('due'), 2),
            ],
            'stock' => ['value' => round((float) $stock->sum('value'), 2), 'below_reorder' => $stock->where('below_reorder', true)->count(), 'items_below_reorder' => $stock->where('below_reorder', true)->take(8)->values()->all()],
            'qc_holds' => collect(['erp_lots', 'erp_bobbins', 'erp_fabric_rolls', 'erp_bales'])->sum(fn (string $table): int => DB::table($table)->where('qc_status', 'hold')->count()),
            'pending_grns' => DB::table('erp_grns')->whereIn('status', ['draft', 'qc_pending'])->count(),
            'charts' => $this->charts(),
            'maintenance' => [
                'open_breakdowns' => DB::table('erp_breakdowns')->whereIn('status', ['open', 'assigned'])->count(),
                'pm_due' => DB::table('erp_pm_schedules')->where('status', 'active')->whereDate('next_due_on', '<=', $today)->count(),
                'downtime_minutes_month' => (int) DB::table('erp_downtime_entries')->where('status', 'logged')->whereDate('entry_date', '>=', $monthStart)->sum('minutes'),
            ],
        ];
    }

    /**
     * Series for the dashboard charts: six-month sales, order status mix, stock by store and receivable ageing.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function charts(): array
    {
        $from = now()->startOfMonth()->subMonths(5);
        $months = collect(range(0, 5))->mapWithKeys(fn (int $offset): array => [$from->copy()->addMonths($offset)->format('Y-m') => 0.0]);

        foreach (DB::table('erp_invoices')->where('status', '!=', 'cancelled')->whereDate('invoice_date', '>=', $from->toDateString())->get(['invoice_date', 'taxable_value']) as $invoice) {
            $key = substr((string) $invoice->invoice_date, 0, 7);

            if ($months->has($key)) {
                $months[$key] = $months[$key] + (float) $invoice->taxable_value;
            }
        }

        $today = now();
        $ageing = ['Not due' => 0.0, '0-30 days' => 0.0, '31-60 days' => 0.0, '60+ days' => 0.0];

        foreach (DB::table('erp_invoices')->whereIn('status', ['draft', 'einvoiced', 'partly_paid'])->get(['due_date', 'total_amount', 'paid_amount']) as $invoice) {
            $due = (float) $invoice->total_amount - (float) $invoice->paid_amount;
            $late = $invoice->due_date === null ? 0 : now()->parse($invoice->due_date)->diffInDays($today, false);
            $bucket = $late <= 0 ? 'Not due' : ($late <= 30 ? '0-30 days' : ($late <= 60 ? '31-60 days' : '60+ days'));
            $ageing[$bucket] += $due;
        }

        return [
            'sales_trend' => $months->map(fn (float $value, string $month): array => ['label' => now()->parse($month.'-01')->format('M y'), 'value' => round($value, 2)])->values()->all(),
            'orders_by_status' => DB::table('erp_sales_orders')->where('status', '!=', 'cancelled')->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status')
                ->map(fn ($total, $status): array => ['label' => str_replace('_', ' ', (string) $status), 'value' => (int) $total])->values()->all(),
            'stock_by_store' => DB::table('erp_stock_ledger')->join('erp_stores', 'erp_stores.id', '=', 'erp_stock_ledger.store_id')->groupBy('erp_stores.name')
                ->selectRaw('erp_stores.name as label, SUM(qty_kg_in - qty_kg_out) as value')->get()->map(fn (object $row): array => ['label' => $row->label, 'value' => round((float) $row->value, 3)])->filter(fn (array $row): bool => $row['value'] > 0)->values()->all(),
            'receivable_ageing' => collect($ageing)->map(fn (float $value, string $label): array => ['label' => $label, 'value' => round($value, 2)])->values()->all(),
        ];
    }

    /**
     * Plant-level material balance: granules in vs tape, fabric, bags out vs scrap and reprocessed.
     *
     * @return array<string, float>
     */
    public function materialBalance(?string $from = null, ?string $to = null): array
    {
        $entries = fn (string $stage) => DB::table('erp_production_entries')->join('erp_work_orders', 'erp_work_orders.id', '=', 'erp_production_entries.work_order_id')
            ->where('erp_production_entries.status', 'verified')->where('erp_work_orders.stage', $stage)
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to));
        $wastage = fn (string $stage): float => round((float) $entries($stage)->sum('wastage_kg'), 3);

        return [
            'granules_in_kg' => round((float) $entries('extrusion')->sum('input_kg'), 3),
            'tape_out_kg' => round((float) $entries('extrusion')->sum('output_kg'), 3),
            'fabric_out_kg' => round((float) $entries('weaving')->sum('output_kg'), 3),
            'bags_out_kg' => round((float) $entries('stitching')->sum('output_kg'), 3),
            'baled_kg' => round((float) $entries('packing')->sum('output_kg'), 3),
            'wastage_extrusion_kg' => $wastage('extrusion'), 'wastage_weaving_kg' => $wastage('weaving'), 'wastage_stitching_kg' => $wastage('stitching'),
            'reprocessed_kg' => round((float) DB::table('erp_reprocess_jobs')->where('status', 'completed')
                ->when($from, fn ($q) => $q->whereDate('job_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('job_date', '<=', $to))->sum('output_kg'), 3),
        ];
    }
}
