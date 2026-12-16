<?php

namespace Database\Seeders;

use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeAddress;
use App\Modules\HRMS\Models\EmployeeBankDetail;
use App\Modules\HRMS\Models\EmployeeEmergencyContact;
use App\Modules\HRMS\Models\EmployeeGrade;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\LeaveAllocation;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Demo HRMS data: company, branches, departments, designations, shifts, holidays, employees,
 * leave types and balances, recent attendance and a few leave applications.
 * Run on demand with `php artisan db:seed --class=HrmsDummyDataSeeder`. Safe to re-run: rows are keyed by code or employee code.
 */
class HrmsDummyDataSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function (): void {
            $company = Company::query()->firstOrCreate(['code' => 'ATHIERA'], [
                'name' => 'Athiera Polymesh LLP', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'country' => 'India',
                'postal_code' => '380001', 'phone' => '+91 79 5555 0100', 'email' => 'hello@athiera.example', 'is_active' => true,
            ]);

            $branches = [];
            foreach ([['Head Office', 'HO', 'Ahmedabad', 'Gujarat'], ['Surat Plant', 'SRT', 'Surat', 'Gujarat'], ['Mumbai Sales Office', 'MUM', 'Mumbai', 'Maharashtra']] as [$name, $code, $city, $state]) {
                $branches[$code] = Branch::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code], [
                    'name' => $name, 'city' => $city, 'state' => $state, 'country' => 'India', 'is_active' => true,
                ]);
            }

            $departments = [];
            foreach ([['Human Resources', 'HR'], ['Production', 'PROD'], ['Sales & Marketing', 'SALES'], ['Finance & Accounts', 'FIN'], ['Quality Control', 'QC'], ['IT', 'IT']] as [$name, $code]) {
                $departments[$code] = Department::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code], ['name' => $name, 'is_active' => true]);
            }

            $designations = [];
            foreach ([['HR', 'HR Manager'], ['HR', 'HR Executive'], ['PROD', 'Plant Manager'], ['PROD', 'Production Supervisor'], ['PROD', 'Machine Operator'], ['SALES', 'Sales Manager'], ['SALES', 'Sales Executive'], ['FIN', 'Accountant'], ['QC', 'QC Analyst'], ['IT', 'Software Developer']] as [$dept, $title]) {
                $designations[$title] = Designation::query()->firstOrCreate(['company_id' => $company->id, 'name' => $title], ['department_id' => $departments[$dept]->id, 'is_active' => true]);
            }

            $grades = [];
            foreach ([['G1', 'Associate', 1], ['G2', 'Senior Associate', 2], ['G3', 'Manager', 3]] as [$code, $name, $level]) {
                $grades[$code] = EmployeeGrade::query()->firstOrCreate(['code' => $code], ['name' => $name, 'level' => $level, 'is_active' => true]);
            }

            $dayShift = Shift::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'DAY'], [
                'name' => 'General Shift', 'start_time' => '09:30:00', 'end_time' => '18:30:00', 'grace_minutes' => 10, 'break_minutes' => 60,
                'full_day_minutes' => 480, 'half_day_minutes' => 240, 'overtime_after_minutes' => 30, 'weekly_offs' => [0], 'is_default' => true, 'is_active' => true,
            ]);
            Shift::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'NIGHT'], [
                'name' => 'Night Shift', 'start_time' => '21:00:00', 'end_time' => '06:00:00', 'grace_minutes' => 10, 'break_minutes' => 60,
                'full_day_minutes' => 480, 'half_day_minutes' => 240, 'overtime_after_minutes' => 30, 'weekly_offs' => [0], 'is_default' => false, 'is_active' => true,
            ]);

            $year = (int) now()->year;
            foreach ([['New Year\'s Day', "$year-01-01"], ['Republic Day', "$year-01-26"], ['Independence Day', "$year-08-15"], ['Gandhi Jayanti', "$year-10-02"], ['Diwali', "$year-11-08"], ['Christmas', "$year-12-25"]] as [$name, $date]) {
                Holiday::query()->firstOrCreate(['company_id' => $company->id, 'branch_id' => null, 'holiday_date' => $date], ['name' => $name, 'type' => 'public', 'is_active' => true]);
            }

            $leaveTypes = [];
            foreach ([['Casual Leave', 'CL', 12, true, null], ['Sick Leave', 'SL', 8, true, null], ['Earned Leave', 'EL', 15, true, null], ['Maternity Leave', 'ML', 26, true, 'female']] as [$name, $code, $days, $paid, $gender]) {
                $leaveTypes[$code] = LeaveType::query()->firstOrCreate(['company_id' => $company->id, 'code' => $code], [
                    'name' => $name, 'is_paid' => $paid, 'days_per_year' => $days, 'accrual_type' => 'yearly', 'allow_half_day' => true, 'gender_restriction' => $gender, 'is_active' => true,
                ]);
            }

            $employees = $this->employees($company, $branches, $departments, $designations, $grades, $dayShift);
            $this->leave($employees, $leaveTypes, $year);
            $this->attendance($employees, $dayShift);
        });
    }

    /**
     * @return array<string, Employee> keyed by employee code
     */
    private function employees(Company $company, array $branches, array $departments, array $designations, array $grades, Shift $shift): array
    {
        $people = [
            // code, first, last, gender, branch, dept, designation, grade, type, joined, manager code
            ['DEMO001', 'Rajesh', 'Mehta', 'male', 'HO', 'HR', 'HR Manager', 'G3', 'full_time', '2019-04-01', null],
            ['DEMO002', 'Priya', 'Shah', 'female', 'HO', 'HR', 'HR Executive', 'G1', 'full_time', '2022-06-15', 'DEMO001'],
            ['DEMO003', 'Amit', 'Patel', 'male', 'SRT', 'PROD', 'Plant Manager', 'G3', 'full_time', '2018-01-10', null],
            ['DEMO004', 'Sunita', 'Desai', 'female', 'SRT', 'PROD', 'Production Supervisor', 'G2', 'full_time', '2020-09-01', 'DEMO003'],
            ['DEMO005', 'Vikram', 'Joshi', 'male', 'SRT', 'PROD', 'Machine Operator', 'G1', 'full_time', '2021-02-20', 'DEMO004'],
            ['DEMO006', 'Kiran', 'Solanki', 'male', 'SRT', 'PROD', 'Machine Operator', 'G1', 'contract', '2024-03-05', 'DEMO004'],
            ['DEMO007', 'Neha', 'Trivedi', 'female', 'MUM', 'SALES', 'Sales Manager', 'G3', 'full_time', '2019-11-18', null],
            ['DEMO008', 'Rohan', 'Kapoor', 'male', 'MUM', 'SALES', 'Sales Executive', 'G1', 'full_time', '2023-01-09', 'DEMO007'],
            ['DEMO009', 'Anjali', 'Nair', 'female', 'MUM', 'SALES', 'Sales Executive', 'G2', 'full_time', '2021-07-26', 'DEMO007'],
            ['DEMO010', 'Mahesh', 'Parmar', 'male', 'HO', 'FIN', 'Accountant', 'G2', 'full_time', '2020-04-13', null],
            ['DEMO011', 'Pooja', 'Bhatt', 'female', 'SRT', 'QC', 'QC Analyst', 'G2', 'full_time', '2022-10-03', 'DEMO003'],
            ['DEMO012', 'Dhruv', 'Chauhan', 'male', 'HO', 'IT', 'Software Developer', 'G2', 'full_time', '2023-08-21', null],
        ];

        $employees = [];

        foreach ($people as $index => [$code, $first, $last, $gender, $branchCode, $deptCode, $title, $gradeCode, $type, $joined, $managerCode]) {
            $employees[$code] = Employee::query()->firstOrCreate(['employee_code' => $code], [
                'company_id' => $company->id, 'branch_id' => $branches[$branchCode]->id, 'department_id' => $departments[$deptCode]->id,
                'designation_id' => $designations[$title]->id, 'grade_id' => $grades[$gradeCode]->id, 'shift_id' => $shift->id,
                'reporting_manager_id' => $managerCode ? $employees[$managerCode]->id : null,
                'first_name' => $first, 'last_name' => $last, 'gender' => $gender,
                'date_of_birth' => CarbonImmutable::parse('1988-03-15')->addMonths($index * 7)->toDateString(),
                'marital_status' => $index % 2 === 0 ? 'married' : 'single', 'blood_group' => ['A+', 'B+', 'O+', 'AB+'][$index % 4],
                'email' => strtolower($first).'.'.strtolower($last).'@athiera.example', 'mobile' => '98765'.str_pad((string) (43210 + $index), 5, '0', STR_PAD_LEFT),
                'employment_type' => $type, 'joining_date' => $joined, 'probation_months' => 6,
                'confirmation_date' => CarbonImmutable::parse($joined)->addMonths(6)->toDateString(),
                'work_location' => $branches[$branchCode]->name, 'status' => 'active',
            ]);

            $employee = $employees[$code];

            EmployeeAddress::query()->firstOrCreate(['employee_id' => $employee->id, 'type' => 'current'], [
                'line' => (10 + $index).', Shanti Society, Satellite Road', 'city' => $branches[$branchCode]->city, 'state' => $branches[$branchCode]->state, 'country' => 'India', 'postal_code' => '380015',
            ]);
            EmployeeBankDetail::query()->firstOrCreate(['employee_id' => $employee->id], [
                'bank_name' => 'State Bank of India', 'account_holder_name' => "$first $last", 'account_number' => '3000'.str_pad((string) (100000 + $index), 8, '0', STR_PAD_LEFT),
                'ifsc_code' => 'SBIN0001234', 'branch_name' => $branches[$branchCode]->city,
            ]);
            EmployeeEmergencyContact::query()->firstOrCreate(['employee_id' => $employee->id, 'name' => "$last Family"], [
                'relationship' => 'Spouse', 'mobile' => '99887'.str_pad((string) (11000 + $index), 5, '0', STR_PAD_LEFT),
            ]);
        }

        foreach (['HR' => 'DEMO001', 'PROD' => 'DEMO003', 'SALES' => 'DEMO007', 'FIN' => 'DEMO010', 'IT' => 'DEMO012', 'QC' => 'DEMO011'] as $deptCode => $headCode) {
            Department::query()->where('company_id', $company->id)->where('code', $deptCode)->whereNull('head_employee_id')->update(['head_employee_id' => $employees[$headCode]->id]);
        }

        return $employees;
    }

    /**
     * @param  array<string, Employee>  $employees
     * @param  array<string, LeaveType>  $leaveTypes
     */
    private function leave(array $employees, array $leaveTypes, int $year): void
    {
        foreach ($employees as $employee) {
            foreach ($leaveTypes as $type) {
                if ($type->gender_restriction !== null && $type->gender_restriction !== $employee->gender) {
                    continue;
                }

                LeaveAllocation::query()->firstOrCreate(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year], ['days' => $type->days_per_year]);
            }
        }

        $samples = [
            ['DEMO005', 'CL', 3, 2, 'approved', 'Family function'],
            ['DEMO008', 'SL', 10, 2, 'approved', 'Fever and rest'],
            ['DEMO009', 'EL', -5, 5, 'pending', 'Vacation'],
            ['DEMO002', 'CL', -12, 1, 'pending', 'Personal work'],
            ['DEMO006', 'SL', 6, 1, 'rejected', 'Medical appointment'],
        ];

        foreach ($samples as [$code, $typeCode, $daysAgo, $length, $status, $reason]) {
            $from = now()->subDays($daysAgo)->startOfDay();

            LeaveApplication::query()->firstOrCreate(['employee_id' => $employees[$code]->id, 'leave_type_id' => $leaveTypes[$typeCode]->id, 'from_date' => $from->toDateString()], [
                'to_date' => $from->copy()->addDays($length - 1)->toDateString(), 'days' => $length, 'reason' => $reason,
                'status' => $status, 'levels' => ['manager', 'hr'], 'current_level' => $status === 'approved' ? 1 : 0,
            ]);
        }
    }

    /**
     * Attendance for the last 30 days, skipping Sundays, with a mix of on-time, late and absent days.
     *
     * @param  array<string, Employee>  $employees
     */
    private function attendance(array $employees, Shift $shift): void
    {
        foreach (array_values($employees) as $employeeIndex => $employee) {
            for ($offset = 1; $offset <= 30; $offset++) {
                $day = now()->subDays($offset)->startOfDay();

                if ($day->isSunday() || $day->lt($employee->joining_date)) {
                    continue;
                }

                $roll = ($employeeIndex * 7 + $offset * 3) % 20;

                if ($roll === 0) {
                    continue;
                }

                $late = $roll % 5 === 0 ? 25 : 0;
                $checkIn = $day->copy()->setTime(9, 30)->addMinutes($late + ($roll % 4));
                $checkOut = $day->copy()->setTime(18, 30)->addMinutes(($roll * 3) % 40);
                $worked = (int) $checkIn->diffInMinutes($checkOut) - $shift->break_minutes;

                Attendance::query()->firstOrCreate(['employee_id' => $employee->id, 'attendance_date' => $day->toDateString()], [
                    'shift_id' => $shift->id, 'check_in_at' => $checkIn, 'check_out_at' => $checkOut,
                    'status' => $late > $shift->grace_minutes ? 'late' : 'present',
                    'late_minutes' => max(0, $late - $shift->grace_minutes), 'early_minutes' => 0, 'worked_minutes' => $worked,
                    'overtime_minutes' => max(0, $worked - $shift->full_day_minutes - $shift->overtime_after_minutes),
                    'source' => 'self', 'approval_status' => 'approved',
                ]);
            }
        }
    }
}
