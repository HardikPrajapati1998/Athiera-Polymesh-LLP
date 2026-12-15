<?php

namespace App\Modules\ERP\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single stock ledger. Every movement is a row in erp_stock_ledger with quantities in kg and in pieces/meters;
 * balances are always derived from the ledger and never edited. Reversals post opposite rows instead of deleting.
 */
class StockService
{
    /** Item group type to the store type that normally holds it. */
    private const STORE_FOR_GROUP = [
        'raw_material' => 'raw_material', 'additive' => 'raw_material', 'reprocessed' => 'raw_material',
        'consumable' => 'consumables', 'packing' => 'consumables', 'spare' => 'spares',
        'finished_goods' => 'finished_goods', 'scrap' => 'scrap',
    ];

    private const STORE_NAMES = [
        'raw_material' => ['RM', 'Raw material store'], 'consumables' => ['CONS', 'Consumables store'], 'tape_wip' => ['TAPE', 'Tape (WIP) store'],
        'fabric_wip' => ['FABRIC', 'Fabric (WIP) store'], 'stitched_wip' => ['WIP', 'Cut / stitched WIP'], 'finished_goods' => ['FG', 'Finished goods store'],
        'scrap' => ['SCRAP', 'Scrap & recycling store'], 'spares' => ['SPARES', 'Spares store'],
    ];

    public function storeIdOfType(string $type): int
    {
        $existing = DB::table('erp_stores')->where('type', $type)->whereNull('deleted_at')->orderBy('id')->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        [$code, $name] = self::STORE_NAMES[$type] ?? [strtoupper($type), ucfirst($type).' store'];

        return (int) DB::table('erp_stores')->insertGetId(['code' => $code, 'name' => $name, 'type' => $type, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function storeIdForItem(int $itemId): int
    {
        $type = DB::table('erp_items')->join('erp_item_groups', 'erp_item_groups.id', '=', 'erp_items.item_group_id')->where('erp_items.id', $itemId)->value('erp_item_groups.type');

        return $this->storeIdOfType(self::STORE_FOR_GROUP[$type] ?? 'raw_material');
    }

    /**
     * Item used for semi-finished stock ('tape_bobbin' or 'fabric_roll'); created on first use so a fresh install works without setup.
     */
    public function wipItemId(string $kind): int
    {
        [$code, $name, $uom] = $kind === 'tape_bobbin' ? ['WIP-TAPE', 'PP/HDPE tape bobbin', 'kg'] : ['WIP-FABRIC', 'Leno fabric roll', 'meter'];

        return $this->ensureItem($code, $name, 'semi_finished', $uom);
    }

    /**
     * Finished-goods item of a bag spec (created from the spec on first use).
     */
    public function bagItemId(int $bagSpecId): int
    {
        $spec = DB::table('erp_bag_specs')->where('id', $bagSpecId)->first(['fg_item_id', 'spec_code', 'version']);

        if ($spec->fg_item_id !== null) {
            return (int) $spec->fg_item_id;
        }

        $itemId = $this->ensureItem("FG-{$spec->spec_code}-V{$spec->version}", "Leno bag {$spec->spec_code} v{$spec->version}", 'finished_goods', 'piece', 5.0, '630533');
        DB::table('erp_bag_specs')->where('id', $bagSpecId)->update(['fg_item_id' => $itemId]);

        return $itemId;
    }

    private function ensureItem(string $code, string $name, string $groupType, string $uom, float $gst = 0, ?string $hsn = null): int
    {
        $existing = DB::table('erp_items')->where('code', $code)->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $groupId = DB::table('erp_item_groups')->where('type', $groupType)->whereNull('deleted_at')->orderBy('id')->value('id')
            ?? DB::table('erp_item_groups')->insertGetId(['code' => strtoupper($groupType), 'name' => ucwords(str_replace('_', ' ', $groupType)), 'type' => $groupType, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('erp_items')->insertGetId([
            'code' => $code, 'name' => $name, 'item_group_id' => $groupId, 'hsn_code' => $hsn, 'gst_rate' => $gst, 'base_uom' => $uom, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Posts one ledger row. Outward movements are rejected when they would drive the item/store/lot balance negative.
     *
     * @param  array{item_id: int, store_id: int, txn_type: string, txn_id?: int|null, lot_id?: int|null, plant_id?: int|null, kg_in?: float|int|string, kg_out?: float|int|string, pcs_in?: float|int|string, pcs_out?: float|int|string, rate?: float|int|string|null, remarks?: string|null, reversal_of_id?: int|null}  $entry
     */
    public function post(array $entry): int
    {
        $kgIn = round((float) ($entry['kg_in'] ?? 0), 3);
        $kgOut = round((float) ($entry['kg_out'] ?? 0), 3);
        $pcsIn = round((float) ($entry['pcs_in'] ?? 0), 3);
        $pcsOut = round((float) ($entry['pcs_out'] ?? 0), 3);

        if ($kgOut > 0 || $pcsOut > 0) {
            $balance = $this->balance($entry['item_id'], $entry['store_id'], $entry['lot_id'] ?? null);

            if ($kgOut > $balance['kg'] + 0.0005 || $pcsOut > $balance['pcs'] + 0.0005) {
                $item = DB::table('erp_items')->where('id', $entry['item_id'])->value('code');

                throw ValidationException::withMessages(['stock' => "Insufficient stock of {$item}: available {$balance['kg']} kg / {$balance['pcs']} pcs."]);
            }
        }

        $rate = isset($entry['rate']) ? (float) $entry['rate'] : $this->valuationRate($entry['item_id']);
        $quantity = ($kgIn - $kgOut) !== 0.0 ? ($kgIn - $kgOut) : ($pcsIn - $pcsOut);

        return (int) DB::table('erp_stock_ledger')->insertGetId([
            'item_id' => $entry['item_id'], 'lot_id' => $entry['lot_id'] ?? null, 'store_id' => $entry['store_id'], 'plant_id' => $entry['plant_id'] ?? null,
            'txn_type' => $entry['txn_type'], 'txn_id' => $entry['txn_id'] ?? null,
            'qty_kg_in' => $kgIn, 'qty_kg_out' => $kgOut, 'qty_pcs_in' => $pcsIn, 'qty_pcs_out' => $pcsOut,
            'rate' => $rate, 'value' => round($quantity * $rate, 2), 'reversal_of_id' => $entry['reversal_of_id'] ?? null,
            'remarks' => $entry['remarks'] ?? null, 'created_by' => Auth::id(), 'posted_at' => now(),
        ]);
    }

    /**
     * Posts opposite rows for every not-yet-reversed row of a document; used when a posted document is cancelled.
     */
    public function reverse(string $txnType, int $txnId, ?string $remarks = null): int
    {
        $rows = DB::table('erp_stock_ledger')->where('txn_type', $txnType)->where('txn_id', $txnId)->whereNull('reversal_of_id')
            ->whereNotIn('id', DB::table('erp_stock_ledger')->whereNotNull('reversal_of_id')->select('reversal_of_id'))
            ->orderByDesc('id')->get();

        foreach ($rows as $row) {
            $this->post([
                'item_id' => $row->item_id, 'store_id' => $row->store_id, 'lot_id' => $row->lot_id, 'plant_id' => $row->plant_id,
                'txn_type' => $txnType, 'txn_id' => $txnId, 'kg_in' => $row->qty_kg_out, 'kg_out' => $row->qty_kg_in,
                'pcs_in' => $row->qty_pcs_out, 'pcs_out' => $row->qty_pcs_in, 'rate' => $row->rate, 'reversal_of_id' => $row->id,
                'remarks' => $remarks ?? 'Reversal of cancelled document',
            ]);
        }

        return $rows->count();
    }

    /**
     * @return array{kg: float, pcs: float}
     */
    public function balance(int $itemId, ?int $storeId = null, ?int $lotId = null): array
    {
        $row = DB::table('erp_stock_ledger')->where('item_id', $itemId)
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->when($lotId !== null, fn ($query) => $query->where('lot_id', $lotId))
            ->selectRaw('COALESCE(SUM(qty_kg_in - qty_kg_out), 0) as kg, COALESCE(SUM(qty_pcs_in - qty_pcs_out), 0) as pcs')->first();

        return ['kg' => round((float) $row->kg, 3), 'pcs' => round((float) $row->pcs, 3)];
    }

    /**
     * Weighted-average valuation rate across the item's current stock, falling back to the latest purchase / price-list rate.
     */
    public function valuationRate(int $itemId): float
    {
        $row = DB::table('erp_stock_ledger')->where('item_id', $itemId)->selectRaw('COALESCE(SUM(value), 0) as value, COALESCE(SUM(qty_kg_in - qty_kg_out), 0) as kg')->first();

        if ((float) $row->kg > 0.0005 && (float) $row->value > 0) {
            return round((float) $row->value / (float) $row->kg, 4);
        }

        $price = DB::table('erp_granule_prices')->where('item_id', $itemId)->where('status', 'active')->orderByDesc('price_date')->orderByDesc('id')->value('rate_per_kg');

        if ($price !== null) {
            return (float) $price;
        }

        return (float) (DB::table('erp_stock_ledger')->where('item_id', $itemId)->where('qty_kg_in', '>', 0)->where('rate', '>', 0)->orderByDesc('id')->value('rate') ?? 0);
    }

    /**
     * Creates a lot or tops up an existing one; the lot row keeps the received/produced totals, stock itself lives in the ledger.
     */
    public function lot(int $itemId, string $lotNo, string $sourceType, ?int $sourceId, float $kg, float $pcs, float $rate, string $qcStatus): int
    {
        $existing = DB::table('erp_lots')->where(['item_id' => $itemId, 'lot_no' => $lotNo])->first();

        if ($existing !== null) {
            DB::table('erp_lots')->where('id', $existing->id)->update(['qty_kg' => $existing->qty_kg + $kg, 'qty_pcs' => $existing->qty_pcs + $pcs, 'updated_at' => now()]);

            return (int) $existing->id;
        }

        return (int) DB::table('erp_lots')->insertGetId([
            'item_id' => $itemId, 'lot_no' => $lotNo, 'source_type' => $sourceType, 'source_id' => $sourceId, 'qty_kg' => $kg, 'qty_pcs' => $pcs,
            'rate' => $rate, 'qc_status' => $qcStatus, 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function barcode(string $entityType, int $entityId, string $code): void
    {
        DB::table('erp_barcodes')->insertOrIgnore(['code' => $code, 'entity_type' => $entityType, 'entity_id' => $entityId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Stock grouped by item and store with reorder status.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function summary(array $filters = []): Collection
    {
        $rows = DB::table('erp_stock_ledger as l')
            ->join('erp_items as i', 'i.id', '=', 'l.item_id')
            ->join('erp_stores as s', 's.id', '=', 'l.store_id')
            ->join('erp_item_groups as g', 'g.id', '=', 'i.item_group_id')
            ->when(! empty($filters['store_id']), fn ($query) => $query->where('l.store_id', $filters['store_id']))
            ->when(! empty($filters['item_id']), fn ($query) => $query->where('l.item_id', $filters['item_id']))
            ->when(! empty($filters['item_group_id']), fn ($query) => $query->where('i.item_group_id', $filters['item_group_id']))
            ->when(! empty($filters['search']), fn ($query) => $query->where(fn ($nested) => $nested->where('i.name', 'like', '%'.$filters['search'].'%')->orWhere('i.code', 'like', '%'.$filters['search'].'%')))
            ->groupBy('l.item_id', 'l.store_id', 'i.code', 'i.name', 'i.reorder_level', 'i.base_uom', 's.name', 'g.type')
            ->selectRaw('l.item_id, l.store_id, i.code as item_code, i.name as item_name, i.base_uom, i.reorder_level, s.name as store_name, g.type as group_type, SUM(l.qty_kg_in - l.qty_kg_out) as qty_kg, SUM(l.qty_pcs_in - l.qty_pcs_out) as qty_pcs, SUM(l.value) as value')
            ->orderBy('i.code')->get();

        return $rows->map(fn (object $row): array => [
            'item_id' => $row->item_id, 'store_id' => $row->store_id, 'item_code' => $row->item_code, 'item_name' => $row->item_name, 'store_name' => $row->store_name, 'group_type' => $row->group_type,
            'base_uom' => $row->base_uom, 'qty_kg' => round((float) $row->qty_kg, 3), 'qty_pcs' => round((float) $row->qty_pcs, 3), 'value' => round((float) $row->value, 2),
            'reorder_level' => (float) $row->reorder_level, 'below_reorder' => (float) $row->reorder_level > 0 && (float) $row->qty_kg < (float) $row->reorder_level,
        ])->filter(fn (array $row): bool => abs($row['qty_kg']) > 0.0005 || abs($row['qty_pcs']) > 0.0005)->values();
    }
}
