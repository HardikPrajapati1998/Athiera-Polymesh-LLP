<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Separation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeparationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Separation::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'type' => ['sometimes', Rule::in(['resignation', 'termination', 'retirement', 'end_of_contract'])],
            'reason' => ['required', 'string', 'max:1000'],
            'requested_last_day' => ['required', 'date', 'after_or_equal:today'],
        ];
    }
}
