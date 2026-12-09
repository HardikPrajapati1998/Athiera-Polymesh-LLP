<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\EmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OfferRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'branch_id' => [$required, 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
            'department_id' => [$required, 'integer', Rule::exists('hrms_departments', 'id')->whereNull('deleted_at')],
            'designation_id' => [$required, 'integer', Rule::exists('hrms_designations', 'id')->whereNull('deleted_at')],
            'grade_id' => ['nullable', 'integer', Rule::exists('hrms_employee_grades', 'id')->whereNull('deleted_at')],
            'employment_type' => [$required, Rule::enum(EmploymentType::class)],
            'joining_date' => [$required, 'date', 'after_or_equal:today'],
            'offered_ctc' => [$required, 'numeric', 'min:0', 'max:999999999'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
