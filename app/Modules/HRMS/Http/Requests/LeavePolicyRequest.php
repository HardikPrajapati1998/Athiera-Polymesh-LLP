<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\LeavePolicy;
use Illuminate\Validation\Rule;

class LeavePolicyRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return LeavePolicy::class;
    }

    protected function routeParameter(): string
    {
        return 'leave_policy';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:100'],
            'levels' => [$required, 'array', 'min:1', 'max:2'],
            'levels.*' => ['string', Rule::in(['manager', 'hr']), 'distinct'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
