<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Holiday;
use Illuminate\Validation\Rule;

class HolidayRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Holiday::class;
    }

    protected function routeParameter(): string
    {
        return 'holiday';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:150'],
            'holiday_date' => [$required, 'date'],
            'type' => ['sometimes', Rule::in(['public', 'restricted', 'company'])],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
