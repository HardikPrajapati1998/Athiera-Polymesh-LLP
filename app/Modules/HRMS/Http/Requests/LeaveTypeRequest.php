<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\LeaveType;
use Illuminate\Validation\Rule;

class LeaveTypeRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return LeaveType::class;
    }

    protected function routeParameter(): string
    {
        return 'leave_type';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'policy_id' => ['nullable', 'integer', Rule::exists('hrms_leave_policies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:100'],
            'code' => [$required, 'string', 'max:30', 'alpha_dash'],
            'is_paid' => ['sometimes', 'boolean'],
            'days_per_year' => ['nullable', 'numeric', 'between:0,365'],
            'accrual_type' => ['sometimes', Rule::in(['yearly', 'monthly'])],
            'max_carry_forward' => ['nullable', 'numeric', 'between:0,365'],
            'max_consecutive_days' => ['nullable', 'integer', 'between:1,365'],
            'min_notice_days' => ['nullable', 'integer', 'between:0,90'],
            'allow_half_day' => ['sometimes', 'boolean'],
            'count_off_days' => ['sometimes', 'boolean'],
            'gender_restriction' => ['nullable', Rule::in(['male', 'female'])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
