<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Modules\ERP\Services\StockService;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\ErpAccessSeeder;
use Database\Seeders\ErpBaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ErpFlowTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/erp';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, ErpAccessSeeder::class, ErpBaselineSeeder::class]);
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::query()->where('slug', 'erp-super-admin')->firstOrFail());
    }

    public function test_seeder_registers_erp_modules_permissions_and_roles(): void
    {
        $this->assertDatabaseHas('modules', ['code' => 'erp']);
        $this->assertDatabaseHas('modules', ['code' => 'erp.production']);
        $this->assertDatabaseHas('permissions', ['code' => 'erp.grns.accept']);
        $this->assertDatabaseHas('permissions', ['code' => 'erp.production-entries.verify']);
        $this->assertDatabaseHas('permissions', ['code' => 'erp.dispatches.invoice']);

        $storeKeeper = Role::query()->where('slug', 'erp-store-keeper')->firstOrFail()->permissions()->pluck('code');
        $this->assertTrue($storeKeeper->contains('erp.grns.accept'));
        $this->assertFalse($storeKeeper->contains('erp.dispatches.invoice'));
        $this->assertFalse(Role::query()->where('slug', 'erp-sales')->firstOrFail()->permissions()->where('code', 'like', '%.delete')->exists());
    }

    public function test_users_without_permission_are_forbidden_and_guests_unauthenticated(): void
    {
        $this->getJson(self::BASE.'/resources/items')->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/resources/items')->assertForbidden();
        $this->actingAs($user, 'sanctum')->postJson(self::BASE.'/resources/items', [])->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/lookups/items')->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson(self::BASE.'/dashboard')->assertForbidden();
    }

    public function test_blank_optional_fields_fall_back_to_column_defaults(): void
    {
        $group = DB::table('erp_item_groups')->where('code', 'PP')->value('id');
        $payload = ['code' => 'BLANK-1', 'name' => 'Blank optionals', 'item_group_id' => $group, 'gst_rate' => null, 'reorder_level' => null];

        $id = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/items', $payload)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('erp_items', ['id' => $id, 'gst_rate' => 0, 'reorder_level' => 0]);

        DB::table('erp_items')->where('id', $id)->update(['gst_rate' => 5]);
        $this->actingAs($this->admin, 'sanctum')->putJson(self::BASE."/resources/items/{$id}", $payload)->assertOk();
        $this->assertDatabaseHas('erp_items', ['id' => $id, 'gst_rate' => 5]);
    }

    public function test_master_crud_validation_unique_codes_and_soft_delete(): void
    {
        $group = DB::table('erp_item_groups')->where('code', 'PP')->value('id');

        $this->post_('items', ['code' => 'pp-h110', 'name' => 'PP H110MA', 'item_group_id' => $group, 'base_uom' => 'kg', 'gst_rate' => 18])->assertCreated()->assertJsonPath('data.code', 'PP-H110');
        $this->post_('items', ['code' => 'PP-H110', 'name' => 'Duplicate', 'item_group_id' => $group, 'base_uom' => 'kg'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->post_('items', ['code' => 'X1', 'name' => 'Bad', 'item_group_id' => 9999, 'base_uom' => 'furlong'])->assertUnprocessable()->assertJsonValidationErrors(['item_group_id', 'base_uom']);

        $id = DB::table('erp_items')->where('code', 'PP-H110')->value('id');
        $this->actingAs($this->admin, 'sanctum')->putJson(self::BASE."/resources/items/{$id}", ['name' => 'PP Homo H110MA'])->assertOk()->assertJsonPath('data.name', 'PP Homo H110MA');
        $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/resources/items?search=H110')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.item_group_id_label', 'PP - Polypropylene granules');
        $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/lookups/items?search=H110')->assertOk()->assertJsonPath('data.0.label', 'PP-H110 - PP Homo H110MA');

        $this->actingAs($this->admin, 'sanctum')->deleteJson(self::BASE."/resources/items/{$id}")->assertOk();
        $this->assertSoftDeleted('erp_items', ['id' => $id]);
        $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/resources/items')->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'erp.items.deleted']);
    }

    public function test_documents_are_numbered_locked_after_leaving_draft_and_cancelled_not_deleted(): void
    {
        $ids = $this->basicMasters();
        $po = $this->purchaseOrder($ids, 500);

        $this->assertMatchesRegularExpression('#^PO/\d{4}-\d{2}/0001$#', $po['po_no']);
        $this->assertEqualsWithDelta(500 * 100 * 1.18, (float) $po['total_amount'], 0.01);

        $this->actingAs($this->admin, 'sanctum')->deleteJson(self::BASE."/resources/purchase-orders/{$po['id']}")->assertForbidden();
        $this->transition('purchase-orders', $po['id'], 'pending_approval');
        $this->actingAs($this->admin, 'sanctum')->putJson(self::BASE."/resources/purchase-orders/{$po['id']}", ['payment_terms' => '30 days'])->assertUnprocessable();
        $this->transition('purchase-orders', $po['id'], 'approved')->assertOk();
        $this->transition('purchase-orders', $po['id'], 'draft')->assertUnprocessable();

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/purchase-orders/{$po['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('erp_purchase_orders', ['id' => $po['id'], 'status' => 'cancelled']);
    }

    public function test_grn_accept_posts_stock_updates_purchase_order_and_cancel_reverses(): void
    {
        $ids = $this->basicMasters();
        $po = $this->approvedPurchaseOrder($ids, 1000);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$this->grnId($po, $ids, 400)}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertEqualsWithDelta(400, $this->balance($ids['pp']), 0.001);
        $this->assertDatabaseHas('erp_purchase_orders', ['id' => $po['id'], 'status' => 'partly_received']);
        $this->assertEquals(1, DB::table('erp_lots')->where('lot_no', 'L-400')->where('qc_status', 'pass')->count());

        $grnId = DB::table('erp_grns')->value('id');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$grnId}/accept")->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/grns/{$grnId}/cancel")->assertOk();
        $this->assertEqualsWithDelta(0, $this->balance($ids['pp']), 0.001);
        $this->assertDatabaseHas('erp_purchase_orders', ['id' => $po['id'], 'status' => 'approved']);
    }

    public function test_partial_acceptance_and_unapproved_po_are_enforced(): void
    {
        $ids = $this->basicMasters();
        $draft = $this->purchaseOrder($ids, 1000);
        $grn = $this->grnId($draft, $ids, 300);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$grn}/accept")->assertUnprocessable();

        $this->transition('purchase-orders', $draft['id'], 'pending_approval');
        $this->transition('purchase-orders', $draft['id'], 'approved');
        $lineId = DB::table('erp_grn_lines')->where('grn_id', $grn)->value('id');

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$grn}/accept", ['accepted' => [$lineId => 301]])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$grn}/accept", ['accepted' => [$lineId => 250]])->assertOk()->assertJsonPath('data.status', 'partly_accepted');
        $this->assertEqualsWithDelta(250, $this->balance($ids['pp']), 0.001);
    }

    public function test_stock_cannot_go_negative_and_adjustments_and_transfers_post_to_the_ledger(): void
    {
        $ids = $this->basicMasters();
        $rm = DB::table('erp_stores')->where('type', 'raw_material')->value('id');
        $scrap = DB::table('erp_stores')->where('type', 'scrap')->value('id');

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/stock/adjust', ['item_id' => $ids['pp'], 'store_id' => $rm, 'qty_kg' => -5, 'reason' => 'Test'])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/stock/adjust', ['item_id' => $ids['pp'], 'store_id' => $rm, 'qty_kg' => 100, 'reason' => 'Opening stock'])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/stock/transfer', ['item_id' => $ids['pp'], 'from_store_id' => $rm, 'to_store_id' => $scrap, 'qty_kg' => 40])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/stock/transfer', ['item_id' => $ids['pp'], 'from_store_id' => $rm, 'to_store_id' => $scrap, 'qty_kg' => 61])->assertUnprocessable();

        $summary = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/stock/summary')->assertOk()->json('data');
        $this->assertEqualsWithDelta(60, collect($summary)->firstWhere('store_id', $rm)['qty_kg'], 0.001);
        $this->assertEqualsWithDelta(40, collect($summary)->firstWhere('store_id', $scrap)['qty_kg'], 0.001);
    }

    public function test_planning_calculation_follows_the_blueprint_formulas(): void
    {
        $ids = $this->basicMasters();

        $plan = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/calculate', ['bag_spec_id' => $ids['spec'], 'qty_bags' => 1000])->assertOk()->json('data');

        $this->assertEqualsWithDelta(1000 * 0.6 / 0.97, $plan['fabric_meters'], 0.01);
        $this->assertEqualsWithDelta(100 / 0.97, $plan['fabric_kg'], 0.01);
        $this->assertEqualsWithDelta(100 / 0.97 / 0.98, $plan['tape_kg'], 0.01);
        $this->assertEqualsWithDelta(100 / 0.97 / 0.98 / 0.97, $plan['granules_kg'], 0.01);
        $this->assertSame('PP-H110', $plan['recipe'][0]['item_code']);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/boms', ['bag_spec_id' => $ids['spec'], 'stage' => 'extrusion', 'input_item_id' => $ids['pp'], 'qty_per_unit' => 0, 'uom' => 'kg', 'std_wastage_percent' => 5])->assertCreated();
        $custom = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/calculate', ['bag_spec_id' => $ids['spec'], 'qty_bags' => 1000])->json('data');
        $this->assertEqualsWithDelta(100 / 0.97 / 0.98 / 0.95, $custom['granules_kg'], 0.01);
    }

    public function test_full_order_to_cash_chain_with_traceability(): void
    {
        $ids = $this->basicMasters();
        $po = $this->approvedPurchaseOrder($ids, 1000);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$this->grnId($po, $ids, 1000)}/accept")->assertOk();

        $so = $this->salesOrder($ids['customer'], $ids['spec'], 1000, 12.5);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');

        $workOrders = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-work-orders', ['sales_order_id' => $so['id']])->assertCreated()->json('data.work_order_ids');
        $this->assertCount(4, $workOrders);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-work-orders', ['sales_order_id' => $so['id']])->assertCreated()->assertJsonPath('data.work_order_ids', []);
        $wo = fn (string $stage): int => (int) DB::table('erp_work_orders')->where('stage', $stage)->value('id');

        $entry = ['work_order_id' => $wo('extrusion'), 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'lot', 'id' => DB::table('erp_lots')->value('id'), 'qty_kg' => 108.451]], 'bobbins' => [['net_kg' => 52], ['net_kg' => 52]], 'wastages' => [['reason_code_id' => $ids['wastage'], 'qty_kg' => 4]]];
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', $entry)->assertUnprocessable();

        foreach (['extrusion', 'weaving', 'stitching', 'packing'] as $stage) {
            $this->transition('work-orders', $wo($stage), 'released')->assertOk();
        }

        $extrusion = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', $entry + ['idempotency_key' => 'dev-1-0001'])->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', $entry + ['idempotency_key' => 'dev-1-0001'])->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('data.id', $extrusion['id']);
        $this->assertEquals(1, DB::table('erp_production_entries')->count());
        $this->assertSame(0, DB::table('erp_stock_ledger')->where('txn_type', 'production')->count());
        $this->assertEqualsWithDelta(0.451, (float) $extrusion['balance_variance_kg'], 0.0001);
        $this->assertEquals(0, (int) $extrusion['balance_flag']);

        $this->verify($extrusion['id']);
        $this->assertEqualsWithDelta(1000 - 108.451, $this->balance($ids['pp']), 0.001);
        $this->assertEquals(2, DB::table('erp_bobbins')->where('status', 'in_stock')->count());

        $bobbinIds = DB::table('erp_bobbins')->pluck('id')->all();
        $weaving = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => $wo('weaving'), 'entry_date' => now()->toDateString(), 'inputs' => array_map(fn (int $id): array => ['type' => 'bobbin', 'id' => $id], $bobbinIds),
            'rolls' => [['meters' => 600, 'net_kg' => 100]], 'wastages' => [['reason_code_id' => $ids['wastage'], 'qty_kg' => 3.5]],
        ])->assertCreated()->json('data');
        $this->verify($weaving['id']);
        $this->assertEquals(2, DB::table('erp_bobbins')->where('status', 'consumed')->count());
        $this->assertEqualsWithDelta(100000 / 600, (float) DB::table('erp_fabric_rolls')->value('gsm_actual'), 0.01);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => $wo('weaving'), 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'bobbin', 'id' => $bobbinIds[0]]], 'rolls' => [['meters' => 1, 'net_kg' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('inputs');

        $stitching = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => $wo('stitching'), 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'roll', 'id' => DB::table('erp_fabric_rolls')->value('id')]],
            'output_pcs' => 1000, 'output_kg' => 98, 'wastages' => [['reason_code_id' => $ids['wastage'], 'qty_kg' => 2]],
        ])->assertCreated()->json('data');
        $this->verify($stitching['id']);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => $wo('packing'), 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'stitched', 'id' => $stitching['id'], 'qty_pcs' => 1200]], 'bales' => [['bag_count' => 1200, 'net_kg' => 90]],
        ])->assertUnprocessable();

        $packing = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => $wo('packing'), 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'stitched', 'id' => $stitching['id'], 'qty_pcs' => 1000]],
            'bales' => [['bag_count' => 500, 'net_kg' => 49], ['bag_count' => 500, 'net_kg' => 49]],
        ])->assertCreated()->json('data');
        $this->verify($packing['id']);

        $this->assertEquals(1000, DB::table('erp_bales')->where('status', 'in_stock')->sum('bag_count'));
        $this->assertDatabaseHas('erp_sales_orders', ['id' => $so['id'], 'status' => 'in_production']);

        $baleNo = DB::table('erp_bales')->value('bale_no');
        $trace = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/traceability/backward?type=bale&code='.urlencode($baleNo))->assertOk()->json('data');
        $stitchedNode = $trace['inputs'][0];
        $lotNode = $stitchedNode['inputs'][0]['inputs'][0]['inputs'][0];
        $this->assertSame('stitched', $stitchedNode['type']);
        $this->assertSame(['lot', 'L-1000', 'GRN'], [$lotNode['type'], $lotNode['label'], substr($lotNode['grn_no'], 0, 3)]);
        $this->assertSame('Test Polymers', $lotNode['supplier']);

        $forward = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/traceability/forward/'.DB::table('erp_lots')->value('id'))->assertOk()->json('data');
        $this->assertCount(2, $forward['bales']);

        $dispatch = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/dispatches', ['sales_order_id' => $so['id'], 'party_id' => $ids['customer'], 'dispatch_date' => now()->toDateString(), 'vehicle_no' => 'gj05ab1234'])->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => 'NOPE'])->assertUnprocessable();

        foreach (DB::table('erp_bales')->pluck('bale_no') as $code) {
            $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $code])->assertOk();
        }

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/invoice")->assertUnprocessable();
        $this->transition('dispatches', $dispatch['id'], 'loaded')->assertOk();

        $invoice = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/invoice")->assertCreated()->json('data');
        $this->assertEqualsWithDelta(12500, (float) $invoice['taxable_value'], 0.01);
        $this->assertEqualsWithDelta(312.5, (float) $invoice['cgst'], 0.01);
        $this->assertEqualsWithDelta(312.5, (float) $invoice['sgst'], 0.01);
        $this->assertEqualsWithDelta(0, (float) $invoice['igst'], 0.01);
        $this->assertEqualsWithDelta(13125, (float) $invoice['total_amount'], 0.01);
        $this->assertDatabaseHas('erp_sales_orders', ['id' => $so['id'], 'status' => 'completed']);
        $this->assertEquals(1000, DB::table('erp_sales_order_lines')->value('dispatched_bags'));
        $this->assertEqualsWithDelta(0, $this->balance(DB::table('erp_items')->where('code', 'like', 'FG-%')->value('id'), DB::table('erp_stores')->where('type', 'finished_goods')->value('id')), 0.001);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/invoices/{$invoice['id']}/einvoice", ['irn' => str_repeat('a', 64), 'ack_no' => '1122'])->assertOk()->assertJsonPath('data.status', 'einvoiced');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/receipts', ['party_id' => $ids['customer'], 'invoice_id' => $invoice['id'], 'receipt_date' => now()->toDateString(), 'amount' => 20000])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/receipts', ['party_id' => $ids['customer'], 'invoice_id' => $invoice['id'], 'receipt_date' => now()->toDateString(), 'amount' => 5000])->assertCreated();
        $this->assertDatabaseHas('erp_invoices', ['id' => $invoice['id'], 'status' => 'partly_paid']);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/receipts', ['party_id' => $ids['customer'], 'invoice_id' => $invoice['id'], 'receipt_date' => now()->toDateString(), 'amount' => 8125])->assertCreated();
        $this->assertDatabaseHas('erp_invoices', ['id' => $invoice['id'], 'status' => 'paid']);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/invoices/{$invoice['id']}/cancel")->assertUnprocessable();

        $balance = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/reports/material-balance')->assertOk()->json('data');
        $this->assertEqualsWithDelta(108.451, $balance['granules_in_kg'], 0.001);
        $this->assertEqualsWithDelta(98, $balance['baled_kg'], 0.001);

        $dashboard = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE.'/dashboard')->assertOk()->json('data');
        $this->assertEqualsWithDelta(12500, $dashboard['sales']['today'], 0.01);
        $this->assertEqualsWithDelta(13125 - 13125, $dashboard['receivables']['outstanding'], 0.01);
    }

    public function test_interstate_invoice_uses_igst_and_cancelling_an_invoice_restores_stock_and_order(): void
    {
        $ids = $this->basicMasters();
        DB::table('erp_parties')->where('id', $ids['customer'])->update(['state_code' => '27']);
        $bale = $this->stockedBale($ids, 200);
        $so = $this->salesOrder($ids['customer'], $ids['spec'], 200, 10.0);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk();

        $dispatch = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/dispatches', ['sales_order_id' => $so['id'], 'party_id' => $ids['customer'], 'dispatch_date' => now()->toDateString()])->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $bale])->assertOk();
        $this->transition('dispatches', $dispatch['id'], 'loaded');
        $invoice = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/invoice")->assertCreated()->json('data');

        $this->assertEqualsWithDelta(100, (float) $invoice['igst'], 0.01);
        $this->assertEqualsWithDelta(0, (float) $invoice['cgst'], 0.01);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/invoices/{$invoice['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertEquals(0, DB::table('erp_sales_order_lines')->value('dispatched_bags'));
        $this->assertEquals('loaded', DB::table('erp_bales')->value('status'));
        $this->assertEqualsWithDelta(20, $this->balance(DB::table('erp_items')->where('code', 'like', 'FG-%')->value('id')), 0.001);
        $this->assertDatabaseHas('erp_sales_orders', ['id' => $so['id'], 'status' => 'confirmed']);
    }

    public function test_dispatch_blocks_bales_of_other_orders_held_bales_and_overloading(): void
    {
        $ids = $this->basicMasters();
        $first = $this->stockedBale($ids, 100);
        $second = $this->stockedBale($ids, 100, 'BALE-B');
        $so = $this->salesOrder($ids['customer'], $ids['spec'], 100, 10.0);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk();
        $dispatch = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/dispatches', ['sales_order_id' => $so['id'], 'party_id' => $ids['customer'], 'dispatch_date' => now()->toDateString()])->assertCreated()->json('data');

        DB::table('erp_bales')->where('bale_no', $second)->update(['qc_status' => 'hold']);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $second])->assertUnprocessable()->assertJsonValidationErrors('code');

        $otherSpec = DB::table('erp_bag_specs')->insertGetId(['spec_code' => 'OTHER', 'version' => 1, 'width_cm' => 30, 'length_cm' => 40, 'bag_weight_g' => 50, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('erp_bales')->where('bale_no', $second)->update(['qc_status' => 'pass', 'bag_spec_id' => $otherSpec]);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $second])->assertUnprocessable();

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $first])->assertOk();
        DB::table('erp_bales')->where('bale_no', $second)->update(['bag_spec_id' => $ids['spec']]);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/dispatches/{$dispatch['id']}/load", ['code' => $second])->assertUnprocessable();
    }

    public function test_credit_limit_puts_order_on_hold_until_overridden(): void
    {
        $ids = $this->basicMasters();
        DB::table('erp_parties')->where('id', $ids['customer'])->update(['credit_limit' => 1000]);
        $so = $this->salesOrder($ids['customer'], $ids['spec'], 1000, 12.5);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'credit_hold')->assertJsonPath('credit.reasons.0', fn (string $reason): bool => str_contains($reason, 'Credit limit'));
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-work-orders', ['sales_order_id' => $so['id']])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/override-credit")->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    public function test_qc_hold_blocks_issue_and_tolerance_failures_cannot_pass(): void
    {
        $ids = $this->basicMasters();
        $po = $this->approvedPurchaseOrder($ids, 500);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$this->grnId($po, $ids, 500)}/accept")->assertOk();
        $lotId = DB::table('erp_lots')->value('id');

        $plan = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/qc-plans', [
            'name' => 'Incoming granules', 'checkpoint' => 'incoming', 'item_id' => $ids['pp'], 'lines' => [['name' => 'MFI', 'uom' => 'g/10min', 'min_value' => 2, 'max_value' => 4]],
        ])->assertCreated()->json('data');
        $paramId = $plan['lines'][0]['id'];
        $inspection = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/qc-inspections', ['qc_plan_id' => $plan['id'], 'entity_type' => 'lot', 'entity_id' => $lotId, 'lines' => [['param_id' => $paramId, 'value' => 5]]])->assertCreated()->json('data');

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/qc-inspections/{$inspection['id']}/decide", ['decision' => 'pass'])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/qc-inspections/{$inspection['id']}/decide", ['decision' => 'hold', 'results' => [['param_id' => $paramId, 'value' => 5]]])->assertOk();
        $this->assertDatabaseHas('erp_lots', ['id' => $lotId, 'qc_status' => 'hold']);
        $this->assertDatabaseHas('erp_qc_results', ['param_id' => $paramId, 'in_tolerance' => false]);

        $so = $this->salesOrder($ids['customer'], $ids['spec'], 100, 12.5);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-work-orders', ['sales_order_id' => $so['id']])->assertCreated();
        $wo = DB::table('erp_work_orders')->where('stage', 'extrusion')->value('id');
        $this->transition('work-orders', $wo, 'released');
        $entry = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', ['work_order_id' => $wo, 'entry_date' => now()->toDateString(), 'inputs' => [['type' => 'lot', 'id' => $lotId, 'qty_kg' => 10]], 'bobbins' => [['net_kg' => 9]]])->assertCreated()->json('data');

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/production-entries/{$entry['id']}/verify")->assertUnprocessable()->assertJsonValidationErrors('inputs');
        $this->assertEqualsWithDelta(500, $this->balance($ids['pp']), 0.001);
    }

    public function test_cancelling_a_verified_entry_reverses_stock_unless_output_was_used(): void
    {
        $ids = $this->basicMasters();
        $po = $this->approvedPurchaseOrder($ids, 500);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$this->grnId($po, $ids, 500)}/accept")->assertOk();
        $so = $this->salesOrder($ids['customer'], $ids['spec'], 100, 12.5);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-work-orders', ['sales_order_id' => $so['id']])->assertCreated();

        foreach (['extrusion', 'weaving'] as $stage) {
            $this->transition('work-orders', DB::table('erp_work_orders')->where('stage', $stage)->value('id'), 'released');
        }

        $extrusion = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => DB::table('erp_work_orders')->where('stage', 'extrusion')->value('id'), 'entry_date' => now()->toDateString(),
            'inputs' => [['type' => 'lot', 'id' => DB::table('erp_lots')->value('id'), 'qty_kg' => 50]], 'bobbins' => [['net_kg' => 40]], 'wastages' => [['reason_code_id' => $ids['wastage'], 'qty_kg' => 9]],
        ])->assertCreated()->json('data');
        $this->assertEquals(1, (int) $extrusion['balance_flag'] === 0 ? 1 : 0);
        $this->verify($extrusion['id']);
        $this->assertEqualsWithDelta(450, $this->balance($ids['pp']), 0.001);

        $weaving = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/production-entries', [
            'work_order_id' => DB::table('erp_work_orders')->where('stage', 'weaving')->value('id'), 'entry_date' => now()->toDateString(),
            'inputs' => [['type' => 'bobbin', 'id' => DB::table('erp_bobbins')->value('id')]], 'rolls' => [['meters' => 100, 'net_kg' => 39]],
        ])->assertCreated()->json('data');
        $this->verify($weaving['id']);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/production-entries/{$extrusion['id']}/cancel")->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/production-entries/{$weaving['id']}/cancel")->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/production-entries/{$extrusion['id']}/cancel")->assertOk();
        $this->assertEqualsWithDelta(500, $this->balance($ids['pp']), 0.001);
        $this->assertEquals(0, DB::table('erp_consumption_links')->count());
    }

    public function test_reprocessing_closes_the_scrap_loop_by_weight(): void
    {
        $ids = $this->basicMasters();
        $scrapItem = $this->item('SCRAP-LUMP', 'Extrusion lumps', 'SCRAP');
        $scrapStore = DB::table('erp_stores')->where('type', 'scrap')->value('id');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/stock/adjust', ['item_id' => $scrapItem, 'store_id' => $scrapStore, 'qty_kg' => 100, 'reason' => 'Opening scrap'])->assertCreated();

        $job = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/reprocess-jobs', ['job_date' => now()->toDateString(), 'output_item_id' => $this->item('REPRO-PP', 'Reprocessed PP', 'REPRO'), 'output_kg' => 90, 'lines' => [['item_id' => $scrapItem, 'qty_kg' => 100]]])->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/reprocess-jobs/{$job['id']}/complete")->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertEqualsWithDelta(10, (float) DB::table('erp_reprocess_jobs')->value('loss_kg'), 0.001);
        $this->assertEqualsWithDelta(0, $this->balance($scrapItem), 0.001);
        $this->assertEqualsWithDelta(90, $this->balance(DB::table('erp_items')->where('code', 'REPRO-PP')->value('id'), DB::table('erp_stores')->where('type', 'raw_material')->value('id')), 0.001);

        $over = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/reprocess-jobs', ['job_date' => now()->toDateString(), 'output_item_id' => $ids['pp'], 'output_kg' => 5, 'lines' => [['item_id' => $scrapItem, 'qty_kg' => 1]]])->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/reprocess-jobs/{$over['id']}/complete")->assertUnprocessable();
    }

    public function test_costing_quote_and_granule_price_simulation(): void
    {
        $ids = $this->basicMasters();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/granule-prices', ['item_id' => $ids['pp'], 'price_date' => now()->toDateString(), 'rate_per_kg' => 100])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/cost-rates', ['stage' => 'extrusion', 'component' => 'power', 'rate_per_kg' => 2, 'effective_from' => now()->subDay()->toDateString()])->assertCreated();

        $cost = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE."/costing/standard/{$ids['spec']}")->assertOk()->json('data');
        $granuleKg = 0.1 / 0.97 / 0.98 / 0.97;
        $this->assertEqualsWithDelta($granuleKg, $cost['granule_kg_per_bag'], 0.0001);
        $this->assertEqualsWithDelta($granuleKg * 100, $cost['material'], 0.001);
        $this->assertEqualsWithDelta(2 * 0.1 / 0.97 / 0.98, $cost['conversion'], 0.001);

        $quote = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/costing/quote', ['bag_spec_id' => $ids['spec'], 'qty_bags' => 1000, 'margin_percent' => 10])->assertOk()->json('data');
        $this->assertEqualsWithDelta($cost['cost_per_bag'] * 1.1, $quote['rate_per_bag'], 0.0001);

        $simulation = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/costing/simulate', ['item_id' => $ids['pp'], 'new_rate' => 110])->assertOk()->json('data');
        $this->assertEqualsWithDelta($granuleKg * 10, $simulation[0]['change_per_bag'], 0.001);
    }

    public function test_quotation_lines_derive_weights_rates_and_totals(): void
    {
        $ids = $this->basicMasters();
        $quote = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/quotations', [
            'party_id' => $ids['customer'], 'quote_date' => now()->toDateString(), 'lines' => [['bag_spec_id' => $ids['spec'], 'qty_bags' => 1000, 'rate_per_kg' => 150]],
        ])->assertCreated()->json('data');

        $this->assertEqualsWithDelta(100, (float) $quote['lines'][0]['qty_kg'], 0.001);
        $this->assertEqualsWithDelta(15, (float) $quote['lines'][0]['rate_per_bag'], 0.001);
        $this->assertEqualsWithDelta(15000, (float) $quote['total_amount'], 0.01);

        $this->transition('quotations', $quote['id'], 'sent')->assertOk();
        $this->actingAs($this->admin, 'sanctum')->putJson(self::BASE."/resources/quotations/{$quote['id']}", ['notes' => 'late edit'])->assertUnprocessable();
    }

    public function test_mrp_generates_an_indent_for_material_shortfalls(): void
    {
        $ids = $this->basicMasters();
        $so = $this->salesOrder($ids['customer'], $ids['spec'], 1000, 12.5);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/sales-orders/{$so['id']}/confirm")->assertOk();

        $requirements = $this->actingAs($this->admin, 'sanctum')->getJson(self::BASE."/planning/requirements/{$so['id']}")->assertOk()->json('data');
        $this->assertEqualsWithDelta(108.451, $requirements['materials'][0]['shortfall'], 0.01);

        $indent = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/planning/generate-indent', ['sales_order_id' => $so['id']])->assertCreated()->json('data');
        $this->assertEquals(1, $indent['lines']);
        $this->assertDatabaseHas('erp_indents', ['id' => $indent['indent_id'], 'source' => 'mrp']);
    }

    public function test_breakdown_close_books_downtime_and_pm_completion_reschedules(): void
    {
        $ids = $this->basicMasters();
        $breakdown = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/breakdowns', ['machine_id' => $ids['machine'], 'reported_at' => now()->subHour()->toDateTimeString(), 'description' => 'Screw jam'])->assertCreated()->json('data');

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/breakdowns/{$breakdown['id']}/close")->assertUnprocessable()->assertJsonValidationErrors('root_cause');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/breakdowns/{$breakdown['id']}/close", ['root_cause' => 'Worn bearing', 'downtime_minutes' => 55])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('erp_downtime_entries', ['machine_id' => $ids['machine'], 'minutes' => 55]);

        $pm = $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/pm-schedules', ['machine_id' => $ids['machine'], 'title' => 'Die cleaning', 'frequency_days' => 15])->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/pm-schedules/{$pm['id']}/complete")->assertOk()->assertJsonPath('data.next_due_on', now()->addDays(15)->toDateString());
    }

    public function test_gate_entry_flags_weighbridge_shortage(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/gate-entries', ['entry_date' => now()->toDateString(), 'vehicle_no' => 'gj01xx0001', 'invoice_weight_kg' => 10000, 'gross_kg' => 14000, 'tare_kg' => 4100])
            ->assertCreated()->assertJsonPath('data.shortage_flag', true)->assertJsonPath('data.vehicle_no', 'GJ01XX0001');
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE.'/resources/gate-entries', ['entry_date' => now()->toDateString(), 'vehicle_no' => 'GJ01XX0002', 'invoice_weight_kg' => 10000, 'gross_kg' => 14000, 'tare_kg' => 3990])
            ->assertCreated()->assertJsonPath('data.shortage_flag', false);
    }

    public function test_role_scoped_users_only_do_what_their_role_allows(): void
    {
        $ids = $this->basicMasters();
        $storeKeeper = User::factory()->create();
        $storeKeeper->roles()->attach(Role::query()->where('slug', 'erp-store-keeper')->firstOrFail());
        $sales = User::factory()->create();
        $sales->roles()->attach(Role::query()->where('slug', 'erp-sales')->firstOrFail());

        $this->actingAs($storeKeeper, 'sanctum')->getJson(self::BASE.'/resources/items')->assertOk();
        $this->actingAs($storeKeeper, 'sanctum')->postJson(self::BASE.'/resources/items', [])->assertForbidden();
        $this->actingAs($storeKeeper, 'sanctum')->postJson(self::BASE.'/resources/dispatches', [])->assertForbidden();
        $this->actingAs($sales, 'sanctum')->getJson(self::BASE.'/resources/sales-orders')->assertOk();
        $this->actingAs($sales, 'sanctum')->postJson(self::BASE.'/resources/grns', [])->assertForbidden();
        $this->actingAs($sales, 'sanctum')->deleteJson(self::BASE."/resources/items/{$ids['pp']}")->assertForbidden();
        $this->actingAs($sales, 'sanctum')->getJson(self::BASE.'/catalog')->assertOk()->assertJsonMissing(['key' => 'grns']);
    }

    public function test_purchase_bill_three_way_match_blocks_overbilling_and_rate_drift(): void
    {
        $ids = $this->basicMasters();
        $po = $this->approvedPurchaseOrder($ids, 1000);
        $grn = $this->grnId($po, $ids, 400);

        $payload = fn (float $kg, float $rate, string $no): array => ['supplier_id' => $ids['supplier'], 'grn_id' => $grn, 'purchase_order_id' => $po['id'], 'supplier_bill_no' => $no, 'bill_date' => now()->toDateString(),
            'lines' => [['item_id' => $ids['pp'], 'qty_kg' => $kg, 'rate' => $rate, 'tax_rate' => 18]]];

        $bill = $this->post_('purchase-bills', $payload(400, 100, 'B-1'))->assertCreated()->json('data');
        $this->assertEqualsWithDelta(47200, (float) $bill['total_amount'], 0.01);
        $this->transition('purchase-bills', $bill['id'], 'pending_approval')->assertOk();
        $this->transition('purchase-bills', $bill['id'], 'approved')->assertUnprocessable();
        $this->assertDatabaseHas('erp_purchase_bills', ['id' => $bill['id'], 'match_status' => 'mismatch']);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/grns/{$grn}/accept")->assertOk();
        $this->transition('purchase-bills', $bill['id'], 'approved')->assertOk();
        $this->assertDatabaseHas('erp_purchase_bills', ['id' => $bill['id'], 'match_status' => 'matched', 'status' => 'approved']);

        $over = $this->post_('purchase-bills', $payload(10, 100, 'B-2'))->assertCreated()->json('data');
        $this->transition('purchase-bills', $over['id'], 'pending_approval')->assertOk();
        $this->transition('purchase-bills', $over['id'], 'approved')->assertUnprocessable();

        $drift = $this->post_('purchase-bills', $payload(5, 110, 'B-3'))->assertCreated()->json('data');
        $this->transition('purchase-bills', $drift['id'], 'pending_approval')->assertOk();
        $this->transition('purchase-bills', $drift['id'], 'approved')->assertUnprocessable();
        $this->assertStringContainsString('PO rate', (string) DB::table('erp_purchase_bills')->where('id', $drift['id'])->value('match_notes'));
    }

    public function test_einvoice_older_than_24_hours_cannot_be_cancelled(): void
    {
        $invoiceId = DB::table('erp_invoices')->insertGetId(['invoice_no' => 'INV/T/1', 'invoice_date' => now()->toDateString(), 'party_id' => $this->partyForInvoice(), 'status' => 'einvoiced', 'irn' => str_repeat('b', 64), 'einvoiced_at' => now()->subHours(30), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/invoices/{$invoiceId}/cancel")->assertUnprocessable()->assertJsonValidationErrors('status');

        DB::table('erp_invoices')->where('id', $invoiceId)->update(['einvoiced_at' => now()->subHours(2)]);
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/invoices/{$invoiceId}/cancel")->assertOk();
    }

    private function partyForInvoice(): int
    {
        return (int) $this->post_('parties', ['type' => 'customer', 'code' => 'CUS-INV', 'name' => 'Invoice Customer', 'state_code' => '24'])->assertCreated()->json('data.id');
    }

    // ---------------------------------------------------------------------------------------------------------- helpers

    /** @return TestResponse<Response> */
    private function post_(string $resource, array $payload)
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/{$resource}", $payload);
    }

    /** @return TestResponse<Response> */
    private function transition(string $resource, int $id, string $to)
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/resources/{$resource}/{$id}/transition", ['to' => $to]);
    }

    private function verify(int $entryId): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson(self::BASE."/production-entries/{$entryId}/verify")->assertOk()->assertJsonPath('data.status', 'verified');
    }

    private function balance(int $itemId, ?int $storeId = null): float
    {
        return (float) DB::table('erp_stock_ledger')->where('item_id', $itemId)->when($storeId, fn ($q) => $q->where('store_id', $storeId))->sum(DB::raw('qty_kg_in - qty_kg_out'));
    }

    private function item(string $code, string $name, string $group): int
    {
        return (int) $this->post_('items', ['code' => $code, 'name' => $name, 'item_group_id' => DB::table('erp_item_groups')->where('code', $group)->value('id'), 'base_uom' => 'kg'])->assertCreated()->json('data.id');
    }

    /**
     * @return array{pp: int, supplier: int, customer: int, spec: int, wastage: int, machine: int}
     */
    private function basicMasters(): array
    {
        $pp = $this->item('PP-H110', 'PP homopolymer H110', 'PP');
        $supplier = (int) $this->post_('parties', ['type' => 'supplier', 'code' => 'SUP1', 'name' => 'Test Polymers', 'state_code' => '24'])->assertCreated()->json('data.id');
        $customer = (int) $this->post_('parties', ['type' => 'customer', 'code' => 'CUS1', 'name' => 'Test Agro Exports', 'state_code' => '24', 'credit_days' => 30])->assertCreated()->json('data.id');
        $spec = (int) $this->post_('bag-specs', ['spec_code' => 'LB-4060', 'width_cm' => 40, 'length_cm' => 60, 'bag_weight_g' => 100, 'approval_status' => 'approved', 'customer_id' => $customer])->assertCreated()->json('data.id');
        $this->post_('recipes', ['code' => 'R-STD', 'tape_type' => 'Standard', 'effective_from' => now()->subDay()->toDateString(), 'lines' => [['item_id' => $pp, 'percent' => 100]]])->assertCreated();
        $machine = (int) $this->post_('machines', ['code' => 'EXT-1', 'name' => 'Extruder 1', 'type' => 'extruder'])->assertCreated()->json('data.id');

        return ['pp' => $pp, 'supplier' => $supplier, 'customer' => $customer, 'spec' => $spec, 'wastage' => (int) DB::table('erp_reason_codes')->where('code', 'LUMP')->value('id'), 'machine' => $machine];
    }

    /**
     * @param  array<string, int>  $ids
     * @return array<string, mixed>
     */
    private function purchaseOrder(array $ids, float $qty): array
    {
        return $this->post_('purchase-orders', ['supplier_id' => $ids['supplier'], 'po_date' => now()->toDateString(), 'lines' => [['item_id' => $ids['pp'], 'qty' => $qty, 'rate' => 100, 'tax_rate' => 18]]])->assertCreated()->json('data');
    }

    /**
     * @param  array<string, int>  $ids
     * @return array<string, mixed>
     */
    private function approvedPurchaseOrder(array $ids, float $qty): array
    {
        $po = $this->purchaseOrder($ids, $qty);
        $this->transition('purchase-orders', $po['id'], 'pending_approval')->assertOk();
        $this->transition('purchase-orders', $po['id'], 'approved')->assertOk();

        return $po;
    }

    /**
     * @param  array<string, mixed>  $po
     * @param  array<string, int>  $ids
     */
    private function grnId(array $po, array $ids, float $kg): int
    {
        $poLine = DB::table('erp_po_lines')->where('purchase_order_id', $po['id'])->value('id');

        return (int) $this->post_('grns', [
            'grn_date' => now()->toDateString(), 'supplier_id' => $ids['supplier'], 'purchase_order_id' => $po['id'], 'invoice_no' => 'SI-1',
            'lines' => [['po_line_id' => $poLine, 'item_id' => $ids['pp'], 'lot_no' => 'L-'.(int) $kg, 'bag_count' => (int) ($kg / 25), 'qty_kg' => $kg, 'rate' => 100]],
        ])->assertCreated()->json('data.id');
    }

    /**
     * @return array<string, mixed>
     */
    private function salesOrder(int $customer, int $spec, int $bags, float $rate): array
    {
        return $this->post_('sales-orders', ['party_id' => $customer, 'so_date' => now()->toDateString(), 'lines' => [['bag_spec_id' => $spec, 'qty_bags' => $bags, 'rate' => $rate, 'rate_basis' => 'bag']]])->assertCreated()->json('data');
    }

    /**
     * Puts a bale of the given bag count straight into finished goods stock.
     *
     * @param  array<string, int>  $ids
     */
    private function stockedBale(array $ids, int $bags, string $baleNo = 'BALE-A'): string
    {
        $itemId = DB::table('erp_items')->where('code', 'like', 'FG-%')->value('id') ?? app(StockService::class)->bagItemId($ids['spec']);
        $store = DB::table('erp_stores')->where('type', 'finished_goods')->value('id');
        app(StockService::class)->post(['item_id' => $itemId, 'store_id' => $store, 'txn_type' => 'adjustment', 'kg_in' => $bags * 0.1, 'pcs_in' => $bags]);
        DB::table('erp_bales')->insert(['bale_no' => $baleNo, 'bag_spec_id' => $ids['spec'], 'item_id' => $itemId, 'bag_count' => $bags, 'net_kg' => $bags * 0.1, 'status' => 'in_stock', 'qc_status' => 'pass', 'created_at' => now(), 'updated_at' => now()]);

        return $baleNo;
    }
}
