<?php

namespace App\Modules\HRMS\Support;

final class Masker
{
    /**
     * Mask everything except the last $visible characters, e.g. XXXXXX1234.
     */
    public static function mask(?string $value, int $visible = 4): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $length = mb_strlen($value);

        return str_repeat('X', max($length - $visible, 0)).mb_substr($value, -min($visible, $length));
    }

    /**
     * Keyed, non-reversible fingerprint used to enforce uniqueness of encrypted identifiers.
     */
    public static function fingerprint(?string $value): ?string
    {
        $normalised = strtoupper(preg_replace('/[\s-]+/', '', (string) $value));

        return $normalised === '' ? null : hash_hmac('sha256', $normalised, (string) config('app.key'));
    }

    /**
     * Prevent spreadsheet formula injection in exported cells.
     */
    public static function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
