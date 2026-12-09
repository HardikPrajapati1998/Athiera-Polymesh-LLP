<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\TrainingEnrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrainingEnrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TrainingEnrollment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_id' => ['required', 'integer', Rule::exists('hrms_training_programs', 'id')->whereNull('deleted_at')],
            'employee_ids' => ['sometimes', 'array', 'min:1', 'max:200'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
        ];
    }
}
