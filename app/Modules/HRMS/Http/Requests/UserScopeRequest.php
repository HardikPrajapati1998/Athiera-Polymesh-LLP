<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermissionTo('hrms.settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scopes' => ['present', 'array', 'max:200'],
            'scopes.*.company_id' => ['nullable', 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'scopes.*.branch_id' => ['nullable', 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->input('scopes', []) as $index => $scope) {
                $companyId = $scope['company_id'] ?? null;
                $branchId = $scope['branch_id'] ?? null;

                if ($branchId !== null && $companyId === null) {
                    $validator->errors()->add("scopes.{$index}.company_id", 'Choose a company when limiting access to a branch.');
                } elseif ($branchId !== null && ! Branch::query()->whereKey($branchId)->where('company_id', $companyId)->exists()) {
                    $validator->errors()->add("scopes.{$index}.branch_id", 'The branch does not belong to the selected company.');
                }
            }
        }];
    }
}
