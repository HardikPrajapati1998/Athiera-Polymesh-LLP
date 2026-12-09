<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Expense;
use Illuminate\Validation\Rule;

class ExpenseRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Expense::class;
    }

    protected function routeParameter(): string
    {
        return 'expense';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'category_id' => [$required, 'integer', Rule::exists('hrms_expense_categories', 'id')->whereNull('deleted_at')],
            'expense_date' => [$required, 'date'],
            'amount' => [$required, 'numeric', 'gt:0', 'max:99999999'],
            'description' => [$required, 'string', 'min:3', 'max:500'],
        ];
    }
}
