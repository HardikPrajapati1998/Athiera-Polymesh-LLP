<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\EmploymentType;
use App\Modules\HRMS\Models\JobRequisition;
use Illuminate\Validation\Rule;

class RequisitionRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return JobRequisition::class;
    }

    protected function routeParameter(): string
    {
        return 'requisition';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
            'department_id' => [$required, 'integer', Rule::exists('hrms_departments', 'id')->whereNull('deleted_at')],
            'designation_id' => [$required, 'integer', Rule::exists('hrms_designations', 'id')->whereNull('deleted_at')],
            'title' => [$required, 'string', 'max:150'],
            'vacancies' => [$required, 'integer', 'min:1', 'max:500'],
            'employment_type' => [$required, Rule::enum(EmploymentType::class)],
            'min_experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'description' => ['nullable', 'string', 'max:5000'],
            'requirements' => ['nullable', 'string', 'max:5000'],
            'closing_date' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
