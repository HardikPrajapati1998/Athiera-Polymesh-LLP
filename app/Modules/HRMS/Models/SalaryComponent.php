<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'code', 'type', 'is_basic', 'is_pf_wage', 'is_esi_wage', 'is_taxable', 'sort_order', 'is_active'])]
class SalaryComponent extends Model
{
    use SoftDeletes;
    use TracksActors;

    protected $table = 'hrms_salary_components';

    protected function casts(): array
    {
        return ['is_basic' => 'boolean', 'is_pf_wage' => 'boolean', 'is_esi_wage' => 'boolean', 'is_taxable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
