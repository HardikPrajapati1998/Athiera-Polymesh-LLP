<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\EmployeeGrade;
use Illuminate\Validation\Rule;

class EmployeeGradeRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return EmployeeGrade::class;
    }

    protected function routeParameter(): string
    {
        return 'grade';
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->has('level') && $this->input('level') === null) {
            $this->merge(['level' => 0]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'name' => [$required, 'string', 'max:100'],
            'code' => [$required, 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('hrms_employee_grades', 'code')->ignore($this->route('grade'))],
            'level' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
