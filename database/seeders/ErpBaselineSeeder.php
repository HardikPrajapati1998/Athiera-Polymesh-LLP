<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Baseline masters every plant needs: units, item groups, the eight stores, work centres and standard wastage / defect / downtime codes.
 * Safe to re-run; existing rows are left untouched.
 */
class ErpBaselineSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $insert = function (string $table, array $keys, array $values) use ($now): void {
            if (! DB::table($table)->where($keys)->exists()) {
                DB::table($table)->insert($keys + $values + ['created_at' => $now, 'updated_at' => $now]);
            }
        };

        foreach (['kg' => 'Kilogram', 'meter' => 'Meter', 'piece' => 'Piece', 'roll' => 'Roll', 'bobbin' => 'Bobbin', 'bale' => 'Bale', 'litre' => 'Litre', 'set' => 'Set'] as $code => $name) {
            $insert('erp_uoms', ['code' => strtoupper($code)], ['name' => $name, 'is_active' => true]);
        }

        foreach ([
            ['PP', 'Polypropylene granules', 'raw_material'], ['HDPE', 'HDPE granules', 'raw_material'], ['LLDPE', 'LLDPE granules', 'raw_material'],
            ['ADD', 'Additives & masterbatch', 'additive'], ['CONS', 'Consumables (thread, drawstring, labels, ink)', 'consumable'], ['PACK', 'Packing material', 'packing'],
            ['SPARE', 'Machine spares', 'spare'], ['SEMI', 'Semi-finished (bobbins, fabric rolls)', 'semi_finished'], ['FG', 'Finished bags', 'finished_goods'],
            ['SCRAP', 'Scrap', 'scrap'], ['REPRO', 'Reprocessed granules', 'reprocessed'],
        ] as [$code, $name, $type]) {
            $insert('erp_item_groups', ['code' => $code], ['name' => $name, 'type' => $type, 'is_active' => true]);
        }

        foreach ([
            ['RM', 'Raw material store', 'raw_material'], ['CONS', 'Consumables store', 'consumables'], ['TAPE', 'Tape (WIP) store', 'tape_wip'], ['FABRIC', 'Fabric (WIP) store', 'fabric_wip'],
            ['WIP', 'Cut / stitched WIP', 'stitched_wip'], ['FG', 'Finished goods store', 'finished_goods'], ['SCRAP', 'Scrap & recycling store', 'scrap'], ['SPARES', 'Spares store', 'spares'],
        ] as [$code, $name, $type]) {
            $insert('erp_stores', ['code' => $code], ['name' => $name, 'type' => $type, 'is_active' => true]);
        }

        foreach ([['EXT', 'Tape extrusion', 'extrusion'], ['WEAV', 'Circular loom weaving', 'weaving'], ['CUT', 'Cutting', 'cutting'], ['STITCH', 'Stitching', 'stitching'], ['PRINT', 'Printing', 'printing'], ['PACK', 'Packing & baling', 'packing'], ['RECY', 'Recycling', 'recycling']] as [$code, $name, $type]) {
            $insert('erp_work_centres', ['code' => $code], ['name' => $name, 'type' => $type, 'is_active' => true]);
        }

        $reasons = [
            'wastage' => ['LUMP' => 'Start-up lumps', 'BREAK' => 'Tape breaks', 'TRIM' => 'Edge trim', 'PURGE' => 'Purging', 'CUTW' => 'Cutting waste', 'REJ' => 'Stitching rejection'],
            'defect' => ['HOLE' => 'Holes in fabric', 'WIDTH' => 'Width out of tolerance', 'SHADE' => 'Colour shade variation', 'STITCH' => 'Stitch defect', 'PRINT' => 'Print defect'],
            'downtime' => ['TBRK' => 'Tape break', 'BOBC' => 'Bobbin change', 'MECH' => 'Mechanical', 'POWER' => 'Power failure', 'NOMAT' => 'No material', 'CHG' => 'Changeover'],
            'rejection' => ['QUAL' => 'Quality rejection', 'SHORT' => 'Short weight'],
        ];

        foreach ($reasons as $kind => $codes) {
            foreach ($codes as $code => $name) {
                $insert('erp_reason_codes', ['kind' => $kind, 'code' => $code], ['name' => $name, 'is_active' => true]);
            }
        }
    }
}
