<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeSalaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'effective_from' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.component_id' => ['required', 'integer', 'distinct', 'exists:hrms_salary_components,id'],
            'items.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
