<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertCandidateRequest extends FormRequest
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
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.now()->subYears(14)->toDateString(), 'after:1940-01-01'],
            'joining_date' => ['nullable', 'date', 'after:1980-01-01'],
            'branch_id' => ['nullable', 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
            'reporting_manager_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('hrms_employees', 'email')],
        ];
    }
}
