<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Department;
use Illuminate\Validation\Rule;

class DepartmentRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Department::class;
    }

    protected function routeParameter(): string
    {
        return 'department';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();
        $companyId = $this->input('company_id', $this->route('department')?->company_id);

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'code' => [$required, 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('hrms_departments', 'code')->where('company_id', $companyId)->ignore($this->route('department'))],
            'head_employee_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
