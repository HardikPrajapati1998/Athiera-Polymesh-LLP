<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Kpi;
use Illuminate\Validation\Rule;

class KpiRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Kpi::class;
    }

    protected function routeParameter(): string
    {
        return 'kpi';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'code' => [$required, 'string', 'max:30', 'alpha_dash'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
