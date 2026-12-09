<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Designation;
use Illuminate\Validation\Rule;

class DesignationRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Designation::class;
    }

    protected function routeParameter(): string
    {
        return 'designation';
    }

    protected function prepareForValidation(): void {}

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', Rule::exists('hrms_departments', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
