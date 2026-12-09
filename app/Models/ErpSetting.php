<?php

namespace App\Models;

use Database\Factories\ErpSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value', 'value_type', 'is_encrypted', 'is_public', 'updated_by'])]
class ErpSetting extends Model
{
    /** @use HasFactory<ErpSettingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean', 'is_public' => 'boolean'];
    }
}
