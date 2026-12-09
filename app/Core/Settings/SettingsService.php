<?php

namespace App\Core\Settings;

use App\Core\Audit\AuditLogger;
use App\Models\ErpSetting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;

class SettingsService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @throws JsonException
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = ErpSetting::query()->where('key', $key)->first();

        return $setting === null ? $default : $this->decode($setting);
    }

    public function decode(ErpSetting $setting): mixed
    {
        $value = $setting->is_encrypted ? Crypt::decryptString($setting->value) : $setting->value;

        return match ($setting->value_type) {
            'integer' => (int) $value,
            'boolean' => in_array(mb_strtolower($value), ['1', 'true', 'yes', 'on'], true),
            'json' => json_decode($value, true, flags: JSON_THROW_ON_ERROR),
            default => $value,
        };
    }

    /**
     * @throws JsonException
     */
    public function put(
        string $key,
        string $value,
        string $valueType,
        bool $isEncrypted,
        bool $isPublic,
        User $actor,
    ): ErpSetting {
        return DB::transaction(function () use ($key, $value, $valueType, $isEncrypted, $isPublic, $actor): ErpSetting {
            $setting = ErpSetting::query()->where('key', $key)->lockForUpdate()->first();
            $oldValues = $setting === null ? [] : [
                'value_type' => $setting->value_type,
                'is_encrypted' => $setting->is_encrypted,
                'is_public' => $setting->is_public,
            ];

            $setting ??= new ErpSetting(['key' => $key]);
            $setting->fill([
                'value' => $isEncrypted ? Crypt::encryptString($value) : $value,
                'value_type' => $valueType,
                'is_encrypted' => $isEncrypted,
                'is_public' => $isPublic,
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->auditLogger->record(
                $actor,
                'core.setting.updated',
                $setting,
                $oldValues,
                [
                    'key' => $key,
                    'value_type' => $valueType,
                    'is_encrypted' => $isEncrypted,
                    'is_public' => $isPublic,
                    'value' => '[redacted]',
                ],
            );

            return $setting;
        });
    }
}
