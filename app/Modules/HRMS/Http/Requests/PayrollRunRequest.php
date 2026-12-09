<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollRunRequest extends FormRequest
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
            'company_id' => ['required', 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'period' => ['required', 'date_format:Y-m'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
