<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Branch;
use Illuminate\Validation\Rule;

class BranchRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Branch::class;
    }

    protected function routeParameter(): string
    {
        return 'branch';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();
        $companyId = $this->input('company_id', $this->route('branch')?->company_id);

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'code' => [$required, 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('hrms_branches', 'code')->where('company_id', $companyId)->ignore($this->route('branch'))],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'contact_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-()\s.]+$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
