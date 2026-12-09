<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Trainer;
use Illuminate\Validation\Rule;

class TrainerRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Trainer::class;
    }

    protected function routeParameter(): string
    {
        return 'trainer';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'employee_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'name' => [Rule::requiredIf(fn (): bool => $this->isMethod('POST') && blank($this->input('employee_id'))), 'nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'expertise' => ['nullable', 'string', 'max:255'],
            'is_external' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
