<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedbackRequest extends FormRequest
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
            'type' => ['required', Rule::in(['praise', 'constructive'])],
            'message' => ['required', 'string', 'min:3', 'max:1500'],
            'cycle_id' => ['nullable', 'integer', 'exists:hrms_review_cycles,id'],
        ];
    }
}
