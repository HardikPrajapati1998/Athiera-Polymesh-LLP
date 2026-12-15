<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\ERP\Services\ProductionService;
use App\Modules\ERP\Services\ResourceService;
use App\Modules\ERP\Services\SalesService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Continues ErpDemoSeeder: runs the demo sales order through extrusion, weaving, stitching, packing, dispatch, invoicing and part payment
 * so the dashboard and reports have data. Safe to re-run: it does nothing once the order has production entries.
 */
class ErpDemoActivitySeeder extends Seeder
{
    public function run(ResourceService $resources, ProductionService $production, SalesService $sales): void
    {
        $order = DB::table('erp_sales_orders')->where('customer_po_no', 'SAE/PO/2026/118')->first();

        if ($order === null) {
            $this->command?->warn('Run ErpDemoSeeder first.');

            return;
        }

        $workOrders = DB::table('erp_work_orders')->join('erp_sales_order_lines', 'erp_sales_order_lines.id', '=', 'erp_work_orders.sales_order_line_id')
            ->where('erp_sales_order_lines.sales_order_id', $order->id)->pluck('erp_work_orders.id', 'erp_work_orders.stage');

        if ($workOrders->count() < 4 || DB::table('erp_production_entries')->whereIn('work_order_id', $workOrders->values())->exists()) {
            $this->command?->warn('Demo production already recorded (or work orders missing); nothing to do.');

            return;
        }

        $actor = User::query()->whereHas('roles', fn ($query) => $query->where('slug', 'erp-super-admin'))->first() ?? User::query()->firstOrFail();
        $day = fn (int $daysAgo): string => now()->subDays($daysAgo)->toDateString();
        $waste = (int) DB::table('erp_reason_codes')->where('code', 'LUMP')->value('id');
        $lot = (int) DB::table('erp_lots')->where('lot_no', 'DEMO-LOT-PP-001')->value('id');
        $machine = fn (string $code): ?int => DB::table('erp_machines')->where('code', $code)->value('id');

        foreach ($workOrders as $workOrderId) {
            $resources->transition('work-orders', (int) $workOrderId, 'released', $actor);
        }

        $record = function (string $stage, int $daysAgo, array $data, ?string $machineCode = null) use ($production, $workOrders, $actor, $day, $machine): int {
            $entry = $production->create($data + ['work_order_id' => $workOrders[$stage], 'entry_date' => $day($daysAgo), 'machine_id' => $machineCode ? $machine($machineCode) : null, 'run_minutes' => 480], $actor);
            $production->verify($entry['id'], $actor);

            return $entry['id'];
        };

        foreach ([6, 5] as $daysAgo) {
            $record('extrusion', $daysAgo, ['inputs' => [['type' => 'lot', 'id' => $lot, 'qty_kg' => 270]], 'bobbins' => array_fill(0, 5, ['net_kg' => 52, 'denier' => 900, 'colour' => 'White']), 'wastages' => [['reason_code_id' => $waste, 'qty_kg' => 10]]], 'DEMO-EXT-1');
        }

        $bobbins = DB::table('erp_bobbins')->where('status', 'in_stock')->orderBy('id')->pluck('id')->all();

        foreach ([[4, 'DEMO-LOOM-1'], [3, 'DEMO-LOOM-2']] as $index => [$daysAgo, $loom]) {
            $record('weaving', $daysAgo, ['inputs' => array_map(fn (int $id): array => ['type' => 'bobbin', 'id' => $id], array_slice($bobbins, $index * 5, 5)), 'rolls' => [['meters' => 1500, 'net_kg' => 250]], 'wastages' => [['reason_code_id' => $waste, 'qty_kg' => 8]]], $loom);
        }

        $rolls = DB::table('erp_fabric_rolls')->where('status', 'in_stock')->orderBy('id')->pluck('id')->all();
        $stitched = [];

        foreach ([[2, 'DEMO-STITCH-1'], [1, 'DEMO-STITCH-1']] as $index => [$daysAgo, $stitcher]) {
            $stitched[] = $record('stitching', $daysAgo, ['inputs' => [['type' => 'roll', 'id' => $rolls[$index]]], 'output_pcs' => 2500, 'output_kg' => 245, 'wastages' => [['reason_code_id' => $waste, 'qty_kg' => 5]]], $stitcher);
        }

        foreach ([[1, 0], [0, 1]] as [$daysAgo, $index]) {
            $record('packing', $daysAgo, ['inputs' => [['type' => 'stitched', 'id' => $stitched[$index], 'qty_pcs' => 2500]], 'bales' => array_fill(0, 5, ['bag_count' => 500, 'net_kg' => 49])]);
        }

        $baleCodes = DB::table('erp_bales')->where('status', 'in_stock')->orderBy('id')->pluck('bale_no')->all();
        $customer = (int) $order->party_id;
        $invoiceIds = [];

        foreach ([[array_slice($baleCodes, 0, 6), 'GJ05AB1234', 70], [array_slice($baleCodes, 6, 4), 'GJ03CD5678', 0]] as [$codes, $vehicle, $backdate]) {
            $dispatch = $resources->create('dispatches', ['sales_order_id' => $order->id, 'party_id' => $customer, 'dispatch_date' => now()->toDateString(), 'vehicle_no' => $vehicle], $actor);

            foreach ($codes as $code) {
                $sales->loadBale($dispatch['id'], $code, $actor);
            }

            $resources->transition('dispatches', $dispatch['id'], 'loaded', $actor);
            $invoiceId = $sales->invoiceDispatch($dispatch['id'], $actor);
            $sales->deliver($dispatch['id'], 'Delivered, POD received (demo)', $actor);

            if ($backdate > 0) {
                DB::table('erp_invoices')->where('id', $invoiceId)->update(['invoice_date' => now()->subDays($backdate)->toDateString(), 'due_date' => now()->subDays($backdate - 45)->toDateString()]);
            }

            $invoiceIds[] = $invoiceId;
        }

        $first = DB::table('erp_invoices')->where('id', $invoiceIds[0])->first();
        $resources->create('receipts', ['party_id' => $customer, 'invoice_id' => $first->id, 'receipt_date' => now()->subDays(20)->toDateString(), 'amount' => round((float) $first->total_amount / 2, 2), 'mode' => 'bank', 'reference' => 'NEFT DEMO-0001'], $actor);

        $this->command?->info('Demo activity created: 8 production entries across 4 stages, 10 bales, 2 dispatches, 2 invoices and 1 part payment.');
    }
}
