<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveAdjustRequest extends FormRequest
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
            'leave_type_id' => ['required', 'integer', Rule::exists('hrms_leave_types', 'id')->whereNull('deleted_at')],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'kind' => ['required', Rule::in(['opening', 'adjustment'])],
            'days' => ['required', 'numeric', 'between:-365,365', 'not_in:0'],
            'note' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
