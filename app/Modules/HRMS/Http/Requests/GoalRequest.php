<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GoalRequest extends FormRequest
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
            'employee_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'cycle_id' => ['nullable', 'integer', 'exists:hrms_review_cycles,id'],
            'kpi_id' => ['nullable', 'integer', 'exists:hrms_kpis,id'],
            'title' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'target' => ['nullable', 'string', 'max:200'],
            'weight' => ['sometimes', 'numeric', 'between:0.1,100'],
            'due_date' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'date'],
        ];
    }
}
