<?php

namespace App\Modules\HRMS\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['separation_id', 'name', 'asset_tag', 'status', 'returned_on', 'note'])]
class SeparationAsset extends Model
{
    protected $table = 'hrms_separation_assets';

    protected function casts(): array
    {
        return ['returned_on' => 'date'];
    }
}
