<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImprovementPlanRequest extends FormRequest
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
            'review_id' => ['nullable', 'integer', 'exists:hrms_reviews,id'],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'actions' => ['required', 'string', 'min:3', 'max:2000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ];
    }
}
