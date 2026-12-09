<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Shift;
use Illuminate\Validation\Rule;

class ShiftRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Shift::class;
    }

    protected function routeParameter(): string
    {
        return 'shift';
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
            'code' => [$required, 'string', 'max:30', 'alpha_dash'],
            'start_time' => [$required, 'date_format:H:i'],
            'end_time' => [$required, 'date_format:H:i', 'different:start_time'],
            'grace_minutes' => ['nullable', 'integer', 'between:0,120'],
            'break_minutes' => ['nullable', 'integer', 'between:0,240'],
            'full_day_minutes' => ['nullable', 'integer', 'between:60,1440'],
            'half_day_minutes' => ['nullable', 'integer', 'between:30,1440', 'lte:full_day_minutes'],
            'overtime_after_minutes' => ['nullable', 'integer', 'between:0,600'],
            'weekly_offs' => ['nullable', 'array', 'max:6'],
            'weekly_offs.*' => ['integer', 'between:0,6', 'distinct'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
