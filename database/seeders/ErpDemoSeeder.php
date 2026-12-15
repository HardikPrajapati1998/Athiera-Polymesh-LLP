<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\ERP\Services\GrnService;
use App\Modules\ERP\Services\PlanningService;
use App\Modules\ERP\Services\ResourceService;
use App\Modules\ERP\Services\SalesService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Optional sample data for trying out the manufacturing ERP (never called from DatabaseSeeder).
 * Run with: php artisan db:seed --class=ErpDemoSeeder. Safe to re-run: it stops if the demo parties already exist.
 */
class ErpDemoSeeder extends Seeder
{
    public function run(ResourceService $resources, GrnService $grns, SalesService $sales, PlanningService $planning): void
    {
        if (DB::table('erp_parties')->where('code', 'DEMO-C1')->exists()) {
            $this->command?->warn('Demo data already present; nothing to do.');

            return;
        }

        $actor = User::query()->whereHas('roles', fn ($query) => $query->where('slug', 'erp-super-admin'))->first() ?? User::query()->firstOrFail();
        $create = fn (string $key, array $data): array => $resources->create($key, $data, $actor);
        $group = fn (string $code): int => (int) DB::table('erp_item_groups')->where('code', $code)->value('id');
        $today = now()->toDateString();

        $items = [];

        foreach ([
            ['DEMO-PP-H110', 'PP homopolymer H110 (raw)', 'PP', '3902', 'Reliance H110MA'],
            ['DEMO-PP-RCP', 'PP raffia grade', 'PP', '3902', 'Haldia R103'],
            ['DEMO-MB-WHT', 'White masterbatch', 'ADD', '3206', null],
            ['DEMO-UV', 'UV stabiliser additive', 'ADD', '3812', null],
            ['DEMO-THREAD', 'Stitching thread', 'CONS', '5508', null],
            ['DEMO-DSTR', 'Drawstring cord', 'CONS', '5607', null],
            ['DEMO-LABEL', 'Printed label', 'PACK', '4821', null],
        ] as [$code, $name, $groupCode, $hsn, $grade]) {
            $items[$code] = $create('items', ['code' => $code, 'name' => $name, 'item_group_id' => $group($groupCode), 'hsn_code' => $hsn, 'gst_rate' => 18, 'base_uom' => 'kg', 'grade' => $grade, 'reorder_level' => 500])['id'];
        }

        $fg = $create('items', ['code' => 'DEMO-FG-4060', 'name' => 'Leno bag 40x60 cm', 'item_group_id' => $group('FG'), 'hsn_code' => '6305', 'gst_rate' => 5, 'base_uom' => 'pcs'])['id'];
        $fg2 = $create('items', ['code' => 'DEMO-FG-5080', 'name' => 'Leno bag 50x80 cm', 'item_group_id' => $group('FG'), 'hsn_code' => '6305', 'gst_rate' => 5, 'base_uom' => 'pcs'])['id'];

        $suppliers = [];

        foreach ([['DEMO-S1', 'Reliance Polymers Distributor', 'Mumbai', 'Maharashtra', '27'], ['DEMO-S2', 'Gujarat Polychem Traders', 'Surat', 'Gujarat', '24'], ['DEMO-S3', 'Sunrise Masterbatch Pvt Ltd', 'Vapi', 'Gujarat', '24']] as [$code, $name, $city, $state, $stateCode]) {
            $suppliers[$code] = $create('parties', ['type' => 'supplier', 'code' => $code, 'name' => $name, 'city' => $city, 'state' => $state, 'state_code' => $stateCode, 'credit_days' => 30, 'contact_person' => 'Purchase desk', 'phone' => '9800000000'])['id'];
        }

        $customers = [];

        foreach ([['DEMO-C1', 'Shree Agro Exports', 'Rajkot', 'Gujarat', '24', 500000, 45], ['DEMO-C2', 'Maharashtra Onion Traders', 'Nashik', 'Maharashtra', '27', 300000, 30], ['DEMO-C3', 'Punjab Potato Growers Co-op', 'Jalandhar', 'Punjab', '03', 200000, 30]] as [$code, $name, $city, $state, $stateCode, $limit, $days]) {
            $customers[$code] = $create('parties', ['type' => 'customer', 'code' => $code, 'name' => $name, 'city' => $city, 'state' => $state, 'state_code' => $stateCode, 'credit_limit' => $limit, 'credit_days' => $days, 'contact_person' => 'Accounts', 'phone' => '9700000000'])['id'];
        }

        $create('parties', ['type' => 'transporter', 'code' => 'DEMO-T1', 'name' => 'Western Roadways', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'state_code' => '24']);

        $workCentre = fn (string $code): int => (int) DB::table('erp_work_centres')->where('code', $code)->value('id');

        foreach ([
            ['DEMO-EXT-1', 'Tape extruder 1', 'EXT', 'extruder', 120, 'kg'], ['DEMO-LOOM-1', 'Circular loom 1', 'WEAV', 'loom', 25, 'meter'], ['DEMO-LOOM-2', 'Circular loom 2', 'WEAV', 'loom', 25, 'meter'],
            ['DEMO-STITCH-1', 'Stitching machine 1', 'STITCH', 'stitching', 400, 'piece'], ['DEMO-CUT-1', 'Cutting machine 1', 'CUT', 'cutting', 600, 'piece'],
        ] as [$code, $name, $centre, $type, $capacity, $uom]) {
            $create('machines', ['code' => $code, 'name' => $name, 'work_centre_id' => $workCentre($centre), 'type' => $type, 'capacity_per_hour' => $capacity, 'capacity_uom' => $uom, 'installed_on' => '2023-04-01']);
        }

        $specs = [];

        foreach ([['DEMO-LB-4060', 40, 60, 100, 'White', $fg, 'DEMO-C1'], ['DEMO-LB-5080', 50, 80, 160, 'Red', $fg2, 'DEMO-C2']] as [$code, $width, $length, $weight, $colour, $fgItem, $customer]) {
            $specs[$code] = $create('bag-specs', ['spec_code' => $code, 'customer_id' => $customers[$customer], 'fg_item_id' => $fgItem, 'width_cm' => $width, 'length_cm' => $length, 'mesh_type' => 'leno', 'bag_weight_g' => $weight, 'colour' => $colour, 'tape_denier' => 900, 'tape_width_mm' => 2.5, 'ppi' => 12, 'uv_percent' => 2, 'approval_status' => 'approved'])['id'];
        }

        $recipe = $create('recipes', ['code' => 'DEMO-RCP-STD', 'tape_type' => 'Standard white tape', 'effective_from' => now()->subMonths(2)->toDateString(), 'lines' => [
            ['item_id' => $items['DEMO-PP-H110'], 'percent' => 90], ['item_id' => $items['DEMO-MB-WHT'], 'percent' => 6], ['item_id' => $items['DEMO-UV'], 'percent' => 4],
        ]])['id'];

        foreach ($specs as $specId) {
            foreach (['extrusion' => 3, 'weaving' => 2, 'stitching' => 3] as $stage => $wastage) {
                $create('boms', ['bag_spec_id' => $specId, 'stage' => $stage, 'input_item_id' => $items['DEMO-PP-H110'], 'qty_per_unit' => 0, 'uom' => 'kg', 'std_wastage_percent' => $wastage]);
            }
        }

        foreach ([['extrusion', 'power', 4.5], ['extrusion', 'labour', 2.0], ['weaving', 'power', 3.0], ['weaving', 'labour', 3.5], ['stitching', 'labour', 5.0], ['packing', 'packing', 1.5]] as [$stage, $component, $rate]) {
            $create('cost-rates', ['stage' => $stage, 'component' => $component, 'rate_per_kg' => $rate, 'effective_from' => now()->subMonths(2)->toDateString()]);
        }

        // Purchase: approved PO, received and accepted so raw material stock exists.
        $po = $create('purchase-orders', ['supplier_id' => $suppliers['DEMO-S1'], 'po_date' => $today, 'payment_terms' => '30 days', 'lines' => [
            ['item_id' => $items['DEMO-PP-H110'], 'qty' => 5000, 'rate' => 98.5, 'tax_rate' => 18], ['item_id' => $items['DEMO-MB-WHT'], 'qty' => 400, 'rate' => 210, 'tax_rate' => 18],
        ]]);
        $resources->transition('purchase-orders', $po['id'], 'pending_approval', $actor);
        $resources->transition('purchase-orders', $po['id'], 'approved', $actor);
        $poLines = DB::table('erp_po_lines')->where('purchase_order_id', $po['id'])->pluck('id', 'item_id');

        $grn = $create('grns', ['grn_date' => $today, 'supplier_id' => $suppliers['DEMO-S1'], 'purchase_order_id' => $po['id'], 'invoice_no' => 'RPD/2026/0412', 'invoice_date' => $today, 'lines' => [
            ['po_line_id' => $poLines[$items['DEMO-PP-H110']], 'item_id' => $items['DEMO-PP-H110'], 'lot_no' => 'DEMO-LOT-PP-001', 'bag_count' => 160, 'qty_kg' => 4000, 'rate' => 98.5],
            ['po_line_id' => $poLines[$items['DEMO-MB-WHT']], 'item_id' => $items['DEMO-MB-WHT'], 'lot_no' => 'DEMO-LOT-MB-001', 'bag_count' => 16, 'qty_kg' => 400, 'rate' => 210],
        ]]);
        $grns->accept($grn['id'], [], $actor);

        // Second PO left in draft and a sample enquiry/quotation so the lists are not empty.
        $create('purchase-orders', ['supplier_id' => $suppliers['DEMO-S2'], 'po_date' => $today, 'lines' => [['item_id' => $items['DEMO-PP-RCP'], 'qty' => 2000, 'rate' => 95, 'tax_rate' => 18]]]);
        $create('enquiries', ['party_id' => $customers['DEMO-C3'], 'source' => 'exhibition', 'bag_spec_id' => $specs['DEMO-LB-4060'], 'qty_bags' => 20000, 'followup_date' => now()->addDays(3)->toDateString(), 'notes' => 'Potato 25 kg packing, wants a sample first.']);

        $quotation = $create('quotations', ['party_id' => $customers['DEMO-C2'], 'quote_date' => $today, 'valid_till' => now()->addDays(15)->toDateString(), 'payment_terms' => '30 days', 'lines' => [
            ['bag_spec_id' => $specs['DEMO-LB-5080'], 'qty_bags' => 10000, 'rate_per_bag' => 9.8],
        ]]);
        $resources->transition('quotations', $quotation['id'], 'sent', $actor);

        // Sales order confirmed and planned into work orders.
        $order = $create('sales-orders', ['party_id' => $customers['DEMO-C1'], 'so_date' => $today, 'customer_po_no' => 'SAE/PO/2026/118', 'payment_terms' => '45 days', 'lines' => [
            ['bag_spec_id' => $specs['DEMO-LB-4060'], 'qty_bags' => 5000, 'rate' => 6.25, 'rate_basis' => 'bag', 'delivery_date' => now()->addDays(14)->toDateString()],
        ]]);
        $sales->confirm($order['id'], $actor);
        $planning->generateWorkOrders($order['id'], $actor);

        $create('sales-orders', ['party_id' => $customers['DEMO-C2'], 'so_date' => $today, 'customer_po_no' => 'MOT/118', 'lines' => [
            ['bag_spec_id' => $specs['DEMO-LB-5080'], 'qty_bags' => 3000, 'rate' => 9.8, 'rate_basis' => 'bag'],
        ]]);

        $this->call(ErpDemoActivitySeeder::class);

        $this->command?->info('ERP demo data created: items, parties, machines, bag specs, recipe, BOM, cost rates, PO + accepted GRN (stock in), quotation, enquiry and confirmed sales order with work orders.');
    }
}
