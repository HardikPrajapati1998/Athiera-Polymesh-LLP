<?php

namespace App\Modules\ERP\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Issues gap-free document numbers per prefix, financial year (April to March) and plant, e.g. SO/2026-27/0001.
 */
class DocumentNumberService
{
    public function financialYear(?CarbonInterface $date = null): string
    {
        $date ??= now();
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    public function next(string $prefix, ?int $plantId = null, ?CarbonInterface $date = null): string
    {
        $financialYear = $this->financialYear($date);
        $plant = $plantId ?? 0;

        return DB::transaction(function () use ($prefix, $financialYear, $plant): string {
            $series = DB::table('erp_number_series')->where(['prefix' => $prefix, 'financial_year' => $financialYear, 'plant_id' => $plant])->lockForUpdate()->first();

            if ($series === null) {
                DB::table('erp_number_series')->insert(['prefix' => $prefix, 'financial_year' => $financialYear, 'plant_id' => $plant, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $number = 1;
            } else {
                $number = $series->last_number + 1;
                DB::table('erp_number_series')->where('id', $series->id)->update(['last_number' => $number, 'updated_at' => now()]);
            }

            return sprintf('%s/%s/%04d', $prefix, $financialYear, $number);
        });
    }
}
