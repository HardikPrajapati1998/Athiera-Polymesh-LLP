<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveAllocateRequest extends FormRequest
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
            'leave_type_id' => ['required', 'integer', Rule::exists('hrms_leave_types', 'id')->whereNull('deleted_at')],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'employee_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'days' => ['nullable', 'numeric', 'between:0,365'],
        ];
    }
}
