<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\EmployeeGrade;
use Illuminate\Database\Eloquent\Builder;

class EmployeeGradeService extends ResourceService
{
    protected function model(): string
    {
        return EmployeeGrade::class;
    }

    protected function auditKey(): string
    {
        return 'grade';
    }

    protected function searchable(): array
    {
        return ['name', 'code'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return EmployeeGrade::query();
    }
}
