<?php

namespace App\Modules\HRMS\Access;

/**
 * Single source of truth for HRMS modules, permissions and default role grants.
 *
 * Permission codes follow `hrms.{resource}.{action}` and are stored in the shared
 * ERP `permissions` table; the sub-modules are rows in the shared `modules` table.
 */
final class HrmsPermissionRegistry
{
    public const MODULE_CODE = 'hrms';

    private const CRUD = ['view', 'create', 'update', 'delete'];

    /**
     * @return array<string, array{name: string, icon: string, resources: array<string, list<string>>}>
     */
    public static function subModules(): array
    {
        return [
            'dashboard' => ['name' => 'HRMS Dashboard', 'icon' => 'overview', 'resources' => ['dashboard' => ['view']]],
            'organization' => ['name' => 'Organization Management', 'icon' => 'bank', 'resources' => [
                'companies' => [...self::CRUD, 'export'],
                'branches' => [...self::CRUD, 'export'],
                'departments' => [...self::CRUD, 'export'],
                'designations' => [...self::CRUD, 'export'],
                'grades' => [...self::CRUD, 'export'],
            ]],
            'employees' => ['name' => 'Employee Management', 'icon' => 'users', 'resources' => [
                'employees' => [...self::CRUD, 'export', 'download', 'view-bank', 'view-identity', 'bulk-action', 'create-login'],
                'profile' => ['view'],
            ]],
            'recruitment' => ['name' => 'Recruitment Management', 'icon' => 'users', 'resources' => [
                'job-requisitions' => [...self::CRUD, 'approve', 'reject'],
                'candidates' => [...self::CRUD, 'export', 'convert'],
                'interviews' => [...self::CRUD],
                'offers' => [...self::CRUD, 'approve', 'reject'],
            ]],
            'onboarding' => ['name' => 'Onboarding Management', 'icon' => 'audit', 'resources' => [
                'onboarding' => [...self::CRUD, 'approve'],
            ]],
            'attendance' => ['name' => 'Attendance Management', 'icon' => 'audit', 'resources' => [
                'attendance' => ['view', 'create', 'update', 'delete', 'approve', 'reject', 'export'],
                'attendance-corrections' => ['view', 'create', 'approve', 'reject'],
            ]],
            'leave' => ['name' => 'Leave Management', 'icon' => 'audit', 'resources' => [
                'leave-types' => self::CRUD,
                'leave-applications' => [...self::CRUD, 'approve', 'reject'],
                'leave-balances' => ['view', 'manage'],
                'holidays' => self::CRUD,
            ]],
            'shifts' => ['name' => 'Shift & Roster Management', 'icon' => 'audit', 'resources' => [
                'shifts' => self::CRUD,
                'rosters' => ['view', 'create', 'update', 'approve', 'delete'],
                'shift-requests' => ['view', 'create', 'approve', 'reject'],
            ]],
            'payroll' => ['name' => 'Payroll Management', 'icon' => 'bank', 'resources' => [
                'payroll' => ['view', 'create', 'update', 'approve', 'process', 'lock', 'export'],
                'payslips' => ['view', 'download'],
                'salary' => ['view', 'manage'],
            ]],
            'expenses' => ['name' => 'Expense & Reimbursement', 'icon' => 'bank', 'resources' => [
                'expenses' => [...self::CRUD, 'approve', 'reject', 'finance', 'pay', 'export'],
                'expense-categories' => self::CRUD,
            ]],
            'performance' => ['name' => 'Performance Management', 'icon' => 'overview', 'resources' => [
                'performance' => [...self::CRUD, 'approve'],
                'performance-cycles' => [...self::CRUD, 'launch', 'close'],
                'kpis' => self::CRUD,
                'rating-scales' => self::CRUD,
                'improvement-plans' => self::CRUD,
            ]],
            'training' => ['name' => 'Training & Development', 'icon' => 'overview', 'resources' => [
                'training' => self::CRUD,
                'training-categories' => self::CRUD,
                'trainers' => self::CRUD,
                'training-programs' => [...self::CRUD, 'publish', 'close'],
            ]],
            'documents' => ['name' => 'Employee Documents', 'icon' => 'audit', 'resources' => [
                'documents' => [...self::CRUD, 'download', 'verify'],
                'document-categories' => self::CRUD,
            ]],
            'separation' => ['name' => 'Employee Separation', 'icon' => 'users', 'resources' => [
                'separation' => ['view', 'create', 'update', 'approve', 'reject', 'clear', 'settle'],
            ]],
            'reports' => ['name' => 'HR Reports', 'icon' => 'audit', 'resources' => [
                'reports' => ['view', 'export'],
            ]],
            'settings' => ['name' => 'HRMS Settings', 'icon' => 'settings', 'resources' => [
                'settings' => ['view', 'manage'],
            ]],
        ];
    }

    /**
     * @return array<string, array{name: string, module: string, sub_module: string, description: string}>
     */
    public static function permissions(): array
    {
        $permissions = [];

        foreach (self::subModules() as $subModuleKey => $subModule) {
            foreach ($subModule['resources'] as $resource => $actions) {
                foreach ($actions as $action) {
                    $code = "hrms.{$resource}.{$action}";
                    $label = ucfirst(str_replace('-', ' ', $action)).' '.str_replace('-', ' ', $resource);
                    $permissions[$code] = [
                        'name' => $label,
                        'module' => self::MODULE_CODE,
                        'sub_module' => $subModuleKey,
                        'description' => "HRMS: {$label}.",
                    ];
                }
            }
        }

        return $permissions;
    }

    /**
     * Default (non-system) HRMS roles with the permission patterns they receive when first created. The hr-manager, hr-executive and employee slugs reuse the starter roles seeded by ERP Core.
     * Patterns use fnmatch syntax; a leading `!` excludes matches.
     *
     * @return array<string, array{name: string, description: string, grants: list<string>}>
     */
    public static function roles(): array
    {
        return [
            'hrms-hr-admin' => ['name' => 'HR Admin', 'description' => 'Full HRMS administration except payroll processing.', 'grants' => ['hrms.*', '!hrms.payroll.process', '!hrms.payroll.lock']],
            'hr-manager' => ['name' => 'HR Manager', 'description' => 'Manages HR operations without deletion, settings or payroll processing.', 'grants' => ['hrms.*', '!*.delete', '!hrms.settings.manage', '!hrms.payroll.process', '!hrms.payroll.lock', '!hrms.salary.manage']],
            'hr-executive' => ['name' => 'HR Executive', 'description' => 'Day-to-day HR data entry.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.companies.view', 'hrms.branches.view', 'hrms.departments.view', 'hrms.designations.view', 'hrms.grades.view',
                'hrms.employees.view', 'hrms.employees.create', 'hrms.employees.update', 'hrms.employees.export',
                'hrms.job-requisitions.view', 'hrms.candidates.view', 'hrms.candidates.create', 'hrms.candidates.update', 'hrms.interviews.*', '!hrms.interviews.delete', 'hrms.offers.view',
                'hrms.onboarding.view', 'hrms.onboarding.create', 'hrms.onboarding.update',
                'hrms.attendance.view', 'hrms.attendance.create', 'hrms.attendance.update', 'hrms.attendance-corrections.view',
                'hrms.leave-types.view', 'hrms.leave-applications.view', 'hrms.leave-balances.view', 'hrms.holidays.view',
                'hrms.shifts.view', 'hrms.rosters.view', 'hrms.rosters.create', 'hrms.shift-requests.view', 'hrms.documents.view', 'hrms.documents.create', 'hrms.documents.update', 'hrms.documents.download', 'hrms.document-categories.view',
                'hrms.separation.view', 'hrms.reports.view',
            ]],
            'hrms-department-manager' => ['name' => 'Department Manager', 'description' => 'Approves and monitors the team within their department.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.employees.view', 'hrms.attendance.view', 'hrms.attendance.approve', 'hrms.attendance-corrections.view', 'hrms.attendance-corrections.approve', 'hrms.attendance-corrections.reject',
                'hrms.leave-applications.view', 'hrms.leave-applications.approve', 'hrms.leave-applications.reject', 'hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject', 'hrms.expense-categories.view', 'hrms.leave-balances.view', 'hrms.holidays.view',
                'hrms.shifts.view', 'hrms.rosters.view', 'hrms.rosters.create', 'hrms.rosters.update', 'hrms.rosters.approve', 'hrms.shift-requests.view', 'hrms.shift-requests.approve', 'hrms.shift-requests.reject', 'hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject',
                'hrms.performance.view', 'hrms.performance.create', 'hrms.performance.update', 'hrms.kpis.view', 'hrms.performance-cycles.view', 'hrms.improvement-plans.view', 'hrms.improvement-plans.create', 'hrms.improvement-plans.update', 'hrms.training.view', 'hrms.training.update', 'hrms.training-programs.view', 'hrms.training-categories.view', 'hrms.trainers.view',
                'hrms.job-requisitions.view', 'hrms.job-requisitions.create', 'hrms.job-requisitions.approve',
                'hrms.separation.view', 'hrms.separation.approve', 'hrms.separation.reject', 'hrms.reports.view',
            ]],
            'hrms-reporting-manager' => ['name' => 'Reporting Manager', 'description' => 'Approves and monitors direct reports.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.employees.view', 'hrms.attendance.view', 'hrms.attendance.approve', 'hrms.attendance-corrections.view', 'hrms.attendance-corrections.approve', 'hrms.attendance-corrections.reject',
                'hrms.leave-applications.view', 'hrms.leave-applications.approve', 'hrms.leave-applications.reject', 'hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject', 'hrms.expense-categories.view', 'hrms.leave-balances.view', 'hrms.holidays.view',
                'hrms.shifts.view', 'hrms.rosters.view', 'hrms.rosters.create', 'hrms.rosters.update', 'hrms.rosters.approve', 'hrms.shift-requests.view', 'hrms.shift-requests.approve', 'hrms.shift-requests.reject', 'hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject',
                'hrms.performance.view', 'hrms.performance.create', 'hrms.performance.update', 'hrms.kpis.view', 'hrms.performance-cycles.view', 'hrms.improvement-plans.view', 'hrms.improvement-plans.create', 'hrms.improvement-plans.update', 'hrms.training.view', 'hrms.training.update', 'hrms.training-programs.view', 'hrms.training-categories.view', 'hrms.trainers.view',
                'hrms.separation.view', 'hrms.separation.approve', 'hrms.separation.reject',
            ]],
            'employee' => ['name' => 'Employee', 'description' => 'Self-service access to own HR records.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.attendance.view', 'hrms.attendance.create', 'hrms.attendance-corrections.view', 'hrms.attendance-corrections.create',
                'hrms.leave-applications.view', 'hrms.leave-applications.create', 'hrms.leave-applications.update', 'hrms.leave-balances.view', 'hrms.holidays.view',
                'hrms.shifts.view', 'hrms.rosters.view', 'hrms.shift-requests.view', 'hrms.shift-requests.create', 'hrms.expenses.view', 'hrms.expenses.create', 'hrms.expenses.update', 'hrms.expense-categories.view', 'hrms.performance.view', 'hrms.performance.create', 'hrms.kpis.view', 'hrms.training.view', 'hrms.training.create', 'hrms.training-programs.view', 'hrms.training-categories.view', 'hrms.trainers.view',
                'hrms.documents.view', 'hrms.documents.create', 'hrms.documents.download', 'hrms.document-categories.view', 'hrms.separation.view', 'hrms.separation.create',
                'hrms.payslips.view', 'hrms.payslips.download',
            ]],
            'hrms-payroll-admin' => ['name' => 'Payroll Admin', 'description' => 'Prepares and processes payroll.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.employees.view', 'hrms.payroll.*', 'hrms.payslips.*', 'hrms.salary.*',
                'hrms.attendance.view', 'hrms.leave-balances.view', 'hrms.holidays.view', 'hrms.reports.view', 'hrms.reports.export',
            ]],
            'hrms-finance-manager' => ['name' => 'Finance Manager', 'description' => 'Approves reimbursements and payroll.', 'grants' => [
                'hrms.dashboard.view', 'hrms.profile.view', 'hrms.expenses.view', 'hrms.expenses.approve', 'hrms.expenses.reject', 'hrms.expenses.finance', 'hrms.expenses.pay', 'hrms.expenses.export', 'hrms.expense-categories.view',
                'hrms.payroll.view', 'hrms.payroll.approve', 'hrms.payroll.export', 'hrms.payslips.view', 'hrms.salary.view', 'hrms.separation.view', 'hrms.separation.settle', 'hrms.separation.clear',
                'hrms.reports.view', 'hrms.reports.export',
            ]],
        ];
    }

    /**
     * @param  list<string>  $patterns
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function resolveGrants(array $patterns, array $codes): array
    {
        $granted = [];

        foreach ($patterns as $pattern) {
            if (str_starts_with($pattern, '!')) {
                $excluded = substr($pattern, 1);
                $granted = array_values(array_filter($granted, fn (string $code): bool => ! fnmatch($excluded, $code)));

                continue;
            }

            foreach ($codes as $code) {
                if (fnmatch($pattern, $code)) {
                    $granted[] = $code;
                }
            }
        }

        return array_values(array_unique($granted));
    }
}
