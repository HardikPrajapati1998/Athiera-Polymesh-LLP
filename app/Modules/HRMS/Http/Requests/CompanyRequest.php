<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Company;
use Illuminate\Validation\Rule;

class CompanyRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Company::class;
    }

    protected function routeParameter(): string
    {
        return 'company';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'name' => [$required, 'string', 'max:150'],
            'code' => [$required, 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('hrms_companies', 'code')->ignore($this->route('company'))],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'incorporation_date' => ['nullable', 'date', 'before_or_equal:today'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-()\s.]+$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'url', 'max:190'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
