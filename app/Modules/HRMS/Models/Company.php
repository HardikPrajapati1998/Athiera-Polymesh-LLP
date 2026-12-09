<?php

namespace App\Modules\HRMS\Models;

use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'code', 'logo_path', 'registration_number', 'tax_number', 'incorporation_date', 'address', 'city', 'state', 'country', 'postal_code', 'phone', 'email', 'website', 'is_active'])]
class Company extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_companies';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'incorporation_date' => 'date'];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function designations(): HasMany
    {
        return $this->hasMany(Designation::class);
    }
}
