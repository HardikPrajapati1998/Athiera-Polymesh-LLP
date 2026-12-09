<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\StatutoryPolicy;
use Illuminate\Validation\Rule;

class StatutoryPolicyRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return StatutoryPolicy::class;
    }

    protected function routeParameter(): string
    {
        return 'statutoryPolicy';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'type' => [$required, Rule::in(['pf', 'esi', 'pt', 'tds', 'overtime'])],
            'effective_from' => [$required, 'date'],
            'config' => [$required, 'array'],
            'note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
