<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\RatingScale;
use Illuminate\Validation\Rule;

class RatingScaleRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return RatingScale::class;
    }

    protected function routeParameter(): string
    {
        return 'ratingScale';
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
            'min_value' => ['sometimes', 'integer', 'between:0,9'],
            'max_value' => ['sometimes', 'integer', 'between:2,10'],
            'labels' => ['nullable', 'array', 'max:10'],
            'labels.*' => ['string', 'max:40'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
