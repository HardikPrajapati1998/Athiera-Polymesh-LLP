<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RosterBulkRequest extends FormRequest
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
            'employee_ids' => ['nullable', 'array', 'max:500'],
            'employee_ids.*' => ['integer', 'distinct'],
            'department_id' => ['nullable', 'integer', Rule::exists('hrms_departments', 'id')->whereNull('deleted_at')],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'shift_id' => ['nullable', 'integer', Rule::exists('hrms_shifts', 'id')->whereNull('deleted_at')],
            'is_off' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
