<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\ReviewCycle;
use Illuminate\Validation\Rule;

class ReviewCycleRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return ReviewCycle::class;
    }

    protected function routeParameter(): string
    {
        return 'reviewCycle';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'rating_scale_id' => [$required, 'integer', Rule::exists('hrms_rating_scales', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'period_start' => [$required, 'date'],
            'period_end' => [$required, 'date'],
            'self_due' => [$required, 'date'],
            'manager_due' => [$required, 'date'],
            'approval_flow' => ['sometimes', Rule::in(['manager', 'manager_hr'])],
        ];
    }
}
