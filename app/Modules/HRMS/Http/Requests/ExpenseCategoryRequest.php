<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\ExpenseCategory;
use Illuminate\Validation\Rule;

class ExpenseCategoryRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return ExpenseCategory::class;
    }

    protected function routeParameter(): string
    {
        return 'expenseCategory';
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
            'max_amount' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'requires_receipt' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
