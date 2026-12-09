<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\EmployeeStatus;
use App\Modules\HRMS\Enums\EmploymentType;
use App\Modules\HRMS\Enums\Gender;
use App\Modules\HRMS\Enums\MaritalStatus;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmployeeRequest extends HrmsFormRequest
{
    private const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected function modelClass(): string
    {
        return Employee::class;
    }

    protected function routeParameter(): string
    {
        return 'employee';
    }

    protected function prepareForValidation(): void
    {
        foreach (['pan_number', 'passport_number'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => strtoupper(preg_replace('/\s+/', '', $this->input($key)))]);
            }
        }

        if (is_string($this->input('aadhaar_number'))) {
            $this->merge(['aadhaar_number' => preg_replace('/\D+/', '', $this->input('aadhaar_number'))]);
        }

        if (is_string($this->input('bank.ifsc_code'))) {
            $this->merge(['bank' => [...$this->input('bank'), 'ifsc_code' => strtoupper(trim($this->input('bank.ifsc_code')))]]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();
        $employee = $this->route('employee');
        $phone = ['string', 'max:30', 'regex:/^[0-9+\-()\s.]{6,30}$/'];

        return [
            'first_name' => [$required, 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'gender' => [$required, Rule::enum(Gender::class)],
            'date_of_birth' => [$required, 'date', 'before_or_equal:'.now()->subYears(14)->toDateString(), 'after:1940-01-01'],
            'marital_status' => ['nullable', Rule::enum(MaritalStatus::class)],
            'blood_group' => ['nullable', Rule::in(self::BLOOD_GROUPS)],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('hrms_employees', 'email')->ignore($employee)],
            'personal_email' => ['nullable', 'email', 'max:190'],
            'mobile' => [$required, ...$phone],

            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'branch_id' => [$required, 'integer', Rule::exists('hrms_branches', 'id')->whereNull('deleted_at')],
            'department_id' => [$required, 'integer', Rule::exists('hrms_departments', 'id')->whereNull('deleted_at')],
            'designation_id' => [$required, 'integer', Rule::exists('hrms_designations', 'id')->whereNull('deleted_at')],
            'grade_id' => ['nullable', 'integer', Rule::exists('hrms_employee_grades', 'id')->whereNull('deleted_at')],
            'shift_id' => ['nullable', 'integer', Rule::exists('hrms_shifts', 'id')->whereNull('deleted_at')],
            'reporting_manager_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'secondary_manager_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
            'employment_type' => [$required, Rule::enum(EmploymentType::class)],
            'joining_date' => [$required, 'date', 'after:1980-01-01'],
            'probation_months' => ['nullable', 'integer', 'min:0', 'max:36'],
            'confirmation_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'work_location' => ['nullable', 'string', 'max:150'],
            'status' => ['sometimes', Rule::enum(EmployeeStatus::class)],
            'effective_date' => ['nullable', 'date'],
            'change_reason' => ['nullable', 'string', 'max:255'],

            'addresses' => ['sometimes', 'array'],
            'addresses.*.line' => ['nullable', 'string', 'max:1000'],
            'addresses.*.city' => ['nullable', 'string', 'max:100'],
            'addresses.*.state' => ['nullable', 'string', 'max:100'],
            'addresses.*.country' => ['nullable', 'string', 'max:100'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20'],

            'pan_number' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'aadhaar_number' => ['nullable', 'digits:12'],
            'passport_number' => ['nullable', 'alpha_num', 'between:6,12'],
            'other_id_type' => ['nullable', 'string', 'max:60'],
            'other_id_number' => ['nullable', 'string', 'max:60'],

            'bank' => ['sometimes', 'nullable', 'array'],
            'bank.bank_name' => ['required_with:bank', 'string', 'max:150'],
            'bank.account_holder_name' => ['required_with:bank', 'string', 'max:150'],
            'bank.account_number' => ['required_with:bank', 'digits_between:6,20'],
            'bank.ifsc_code' => ['required_with:bank', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank.branch_name' => ['nullable', 'string', 'max:150'],

            'emergency_contacts' => ['sometimes', 'array', 'max:5'],
            'emergency_contacts.*.name' => ['required', 'string', 'max:150'],
            'emergency_contacts.*.relationship' => ['required', 'string', 'max:60'],
            'emergency_contacts.*.mobile' => ['required', ...$phone],
            'emergency_contacts.*.address' => ['nullable', 'string', 'max:1000'],

            'education' => ['sometimes', 'array', 'max:20'],
            'education.*.qualification' => ['required', 'string', 'max:150'],
            'education.*.institution' => ['required', 'string', 'max:200'],
            'education.*.passing_year' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'education.*.grade' => ['nullable', 'string', 'max:60'],

            'experiences' => ['sometimes', 'array', 'max:20'],
            'experiences.*.previous_company' => ['required', 'string', 'max:200'],
            'experiences.*.previous_designation' => ['nullable', 'string', 'max:150'],
            'experiences.*.from_date' => ['nullable', 'date'],
            'experiences.*.to_date' => ['nullable', 'date', 'after_or_equal:experiences.*.from_date'],
            'experiences.*.previous_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $employee = $this->route('employee');
            $get = fn (string $key) => $this->has($key) ? $this->input($key) : $employee?->{$key};
            $companyId = (int) $get('company_id');
            $user = $this->user();

            if (! Branch::query()->whereKey($get('branch_id'))->where('company_id', $companyId)->exists()) {
                $validator->errors()->add('branch_id', 'The branch must belong to the selected company.');
            }

            if (! Department::query()->whereKey($get('department_id'))->where('company_id', $companyId)->exists()) {
                $validator->errors()->add('department_id', 'The department must belong to the selected company.');
            }

            $designation = Designation::query()->whereKey($get('designation_id'))->where('company_id', $companyId)->first();

            if ($designation === null) {
                $validator->errors()->add('designation_id', 'The designation must belong to the selected company.');
            } elseif ($designation->department_id !== null && $designation->department_id !== (int) $get('department_id')) {
                $validator->errors()->add('designation_id', 'The designation belongs to a different department.');
            }

            foreach (['reporting_manager_id', 'secondary_manager_id'] as $key) {
                $managerId = $get($key);

                if ($managerId === null) {
                    continue;
                }

                if ($employee !== null && (int) $managerId === $employee->getKey()) {
                    $validator->errors()->add($key, 'An employee cannot report to themselves.');
                } elseif (! Employee::query()->whereKey($managerId)->where('company_id', $companyId)->exists()) {
                    $validator->errors()->add($key, 'The manager must belong to the same company.');
                }
            }

            if ($this->has('bank') && ! $user->hasPermissionTo('hrms.employees.view-bank')) {
                $validator->errors()->add('bank', 'You are not allowed to manage bank details.');
            }

            foreach (['pan_number', 'aadhaar_number', 'passport_number', 'other_id_number', 'other_id_type'] as $key) {
                if ($this->filled($key) && ! $user->hasPermissionTo('hrms.employees.view-identity')) {
                    $validator->errors()->add($key, 'You are not allowed to manage identity details.');
                }
            }

            foreach ($this->input('experiences', []) as $index => $experience) {
                if (filled($experience['previous_salary'] ?? null) && ! $user->hasPermissionTo('hrms.salary.view')) {
                    $validator->errors()->add("experiences.{$index}.previous_salary", 'You are not allowed to record salary information.');
                }
            }
        }];
    }
}
