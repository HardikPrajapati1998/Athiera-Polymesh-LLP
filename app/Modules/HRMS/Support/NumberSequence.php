<?php

namespace App\Modules\HRMS\Support;

use Illuminate\Support\Facades\DB;

/**
 * Concurrency-safe, configurable number generator (employee IDs and similar).
 */
class NumberSequence
{
    public function next(string $key, string $defaultPrefix = '', int $defaultPadding = 5): string
    {
        return DB::transaction(function () use ($key, $defaultPrefix, $defaultPadding): string {
            DB::table('hrms_number_sequences')->insertOrIgnore([
                'key' => $key, 'prefix' => $defaultPrefix, 'next_number' => 1, 'padding' => $defaultPadding,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $row = DB::table('hrms_number_sequences')->where('key', $key)->lockForUpdate()->first();
            DB::table('hrms_number_sequences')->where('key', $key)->update(['next_number' => $row->next_number + 1, 'updated_at' => now()]);

            return $row->prefix.str_pad((string) $row->next_number, (int) $row->padding, '0', STR_PAD_LEFT);
        });
    }
}
