<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value', 'updated_by'])]
class Setting extends Model
{
    protected $table = 'hrms_settings';

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
