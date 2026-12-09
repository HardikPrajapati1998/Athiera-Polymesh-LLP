<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\SalaryComponent;
use Illuminate\Validation\Rule;

class SalaryComponentRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return SalaryComponent::class;
    }

    protected function routeParameter(): string
    {
        return 'salaryComponent';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:100'],
            'code' => [$required, 'string', 'max:30', 'alpha_dash'],
            'type' => [$required, Rule::in(['earning', 'deduction'])],
            'is_basic' => ['sometimes', 'boolean'],
            'is_pf_wage' => ['sometimes', 'boolean'],
            'is_esi_wage' => ['sometimes', 'boolean'],
            'is_taxable' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
