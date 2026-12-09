<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollAdjustmentRequest extends FormRequest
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
            'period' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::in(['bonus', 'incentive', 'deduction'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }
}
