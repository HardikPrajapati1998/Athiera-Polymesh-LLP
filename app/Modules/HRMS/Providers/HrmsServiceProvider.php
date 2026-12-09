<?php

namespace App\Modules\HRMS\Providers;

use App\Modules\HRMS\Console\AccrueLeaveCommand;
use App\Modules\HRMS\Console\CelebrationsCommand;
use App\Modules\HRMS\Console\DocumentRemindersCommand;
use App\Modules\HRMS\Console\GenerateDocsCommand;
use App\Modules\HRMS\Models\Attendance;
use App\Modules\HRMS\Models\AttendanceCorrection;
use App\Modules\HRMS\Models\Branch;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateInterview;
use App\Modules\HRMS\Models\CandidateOffer;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\Department;
use App\Modules\HRMS\Models\Designation;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Models\EmployeeGrade;
use App\Modules\HRMS\Models\EmployeeSalary;
use App\Modules\HRMS\Models\EmployeeShift;
use App\Modules\HRMS\Models\Expense;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Models\Feedback;
use App\Modules\HRMS\Models\Goal;
use App\Modules\HRMS\Models\Holiday;
use App\Modules\HRMS\Models\ImprovementPlan;
use App\Modules\HRMS\Models\JobPosting;
use App\Modules\HRMS\Models\JobRequisition;
use App\Modules\HRMS\Models\Kpi;
use App\Modules\HRMS\Models\LeaveAllocation;
use App\Modules\HRMS\Models\LeaveApplication;
use App\Modules\HRMS\Models\LeavePolicy;
use App\Modules\HRMS\Models\LeaveType;
use App\Modules\HRMS\Models\Onboarding;
use App\Modules\HRMS\Models\PayrollAdjustment;
use App\Modules\HRMS\Models\PayrollRun;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Models\RatingScale;
use App\Modules\HRMS\Models\Review;
use App\Modules\HRMS\Models\ReviewCycle;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Models\SalaryAdvance;
use App\Modules\HRMS\Models\SalaryComponent;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\Shift;
use App\Modules\HRMS\Models\ShiftChangeRequest;
use App\Modules\HRMS\Models\StatutoryPolicy;
use App\Modules\HRMS\Models\Trainer;
use App\Modules\HRMS\Models\TrainingCategory;
use App\Modules\HRMS\Models\TrainingEnrollment;
use App\Modules\HRMS\Models\TrainingProgram;
use App\Modules\HRMS\Policies\AttendanceCorrectionPolicy;
use App\Modules\HRMS\Policies\AttendancePolicy;
use App\Modules\HRMS\Policies\BranchPolicy;
use App\Modules\HRMS\Policies\CandidatePolicy;
use App\Modules\HRMS\Policies\CompanyPolicy;
use App\Modules\HRMS\Policies\DepartmentPolicy;
use App\Modules\HRMS\Policies\DesignationPolicy;
use App\Modules\HRMS\Policies\DocumentCategoryPolicy;
use App\Modules\HRMS\Policies\EmployeeDocumentPolicy;
use App\Modules\HRMS\Policies\EmployeeGradePolicy;
use App\Modules\HRMS\Policies\EmployeePolicy;
use App\Modules\HRMS\Policies\EmployeeSalaryPolicy;
use App\Modules\HRMS\Policies\EmployeeShiftPolicy;
use App\Modules\HRMS\Policies\ExpenseCategoryPolicy;
use App\Modules\HRMS\Policies\ExpensePolicy;
use App\Modules\HRMS\Policies\FeedbackPolicy;
use App\Modules\HRMS\Policies\GoalPolicy;
use App\Modules\HRMS\Policies\HolidayPolicy;
use App\Modules\HRMS\Policies\ImprovementPlanPolicy;
use App\Modules\HRMS\Policies\InterviewPolicy;
use App\Modules\HRMS\Policies\JobPostingPolicy;
use App\Modules\HRMS\Policies\JobRequisitionPolicy;
use App\Modules\HRMS\Policies\KpiPolicy;
use App\Modules\HRMS\Policies\LeaveApplicationPolicy;
use App\Modules\HRMS\Policies\LeaveBalancePolicy;
use App\Modules\HRMS\Policies\LeavePolicyPolicy;
use App\Modules\HRMS\Policies\LeaveTypePolicy;
use App\Modules\HRMS\Policies\OfferPolicy;
use App\Modules\HRMS\Policies\OnboardingPolicy;
use App\Modules\HRMS\Policies\PayrollAdjustmentPolicy;
use App\Modules\HRMS\Policies\PayrollRunPolicy;
use App\Modules\HRMS\Policies\PayslipPolicy;
use App\Modules\HRMS\Policies\RatingScalePolicy;
use App\Modules\HRMS\Policies\ReviewCyclePolicy;
use App\Modules\HRMS\Policies\ReviewPolicy;
use App\Modules\HRMS\Policies\RosterPolicy;
use App\Modules\HRMS\Policies\SalaryAdvancePolicy;
use App\Modules\HRMS\Policies\SalaryComponentPolicy;
use App\Modules\HRMS\Policies\SeparationPolicy;
use App\Modules\HRMS\Policies\ShiftChangeRequestPolicy;
use App\Modules\HRMS\Policies\ShiftPolicy;
use App\Modules\HRMS\Policies\StatutoryPolicyPolicy;
use App\Modules\HRMS\Policies\TrainerPolicy;
use App\Modules\HRMS\Policies\TrainingCategoryPolicy;
use App\Modules\HRMS\Policies\TrainingEnrollmentPolicy;
use App\Modules\HRMS\Policies\TrainingProgramPolicy;
use App\Modules\HRMS\Services\SettingsService;
use App\Modules\HRMS\Support\ApprovedLeaveResolver;
use App\Modules\HRMS\Support\EmployeeAccess;
use App\Modules\HRMS\Support\HrmsAccessScope;
use App\Modules\HRMS\Support\LeaveDayResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class HrmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HrmsAccessScope::class);
        $this->app->singleton(EmployeeAccess::class);
        $this->app->singleton(SettingsService::class);
        $this->app->bind(LeaveDayResolver::class, ApprovedLeaveResolver::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([AccrueLeaveCommand::class, CelebrationsCommand::class, DocumentRemindersCommand::class, GenerateDocsCommand::class]);
        }

        foreach ([
            Company::class => CompanyPolicy::class,
            Branch::class => BranchPolicy::class,
            Department::class => DepartmentPolicy::class,
            Designation::class => DesignationPolicy::class,
            EmployeeGrade::class => EmployeeGradePolicy::class,
            Employee::class => EmployeePolicy::class,
            Feedback::class => FeedbackPolicy::class,
            Goal::class => GoalPolicy::class,
            ImprovementPlan::class => ImprovementPlanPolicy::class,
            Kpi::class => KpiPolicy::class,
            RatingScale::class => RatingScalePolicy::class,
            Review::class => ReviewPolicy::class,
            ReviewCycle::class => ReviewCyclePolicy::class,
            Expense::class => ExpensePolicy::class,
            ExpenseCategory::class => ExpenseCategoryPolicy::class,
            EmployeeSalary::class => EmployeeSalaryPolicy::class,
            PayrollAdjustment::class => PayrollAdjustmentPolicy::class,
            PayrollRun::class => PayrollRunPolicy::class,
            Payslip::class => PayslipPolicy::class,
            SalaryAdvance::class => SalaryAdvancePolicy::class,
            SalaryComponent::class => SalaryComponentPolicy::class,
            StatutoryPolicy::class => StatutoryPolicyPolicy::class,
            EmployeeShift::class => EmployeeShiftPolicy::class,
            Roster::class => RosterPolicy::class,
            ShiftChangeRequest::class => ShiftChangeRequestPolicy::class,
            LeaveType::class => LeaveTypePolicy::class,
            LeavePolicy::class => LeavePolicyPolicy::class,
            LeaveApplication::class => LeaveApplicationPolicy::class,
            LeaveAllocation::class => LeaveBalancePolicy::class,
            Attendance::class => AttendancePolicy::class,
            AttendanceCorrection::class => AttendanceCorrectionPolicy::class,
            Holiday::class => HolidayPolicy::class,
            Shift::class => ShiftPolicy::class,
            Candidate::class => CandidatePolicy::class,
            CandidateInterview::class => InterviewPolicy::class,
            CandidateOffer::class => OfferPolicy::class,
            JobPosting::class => JobPostingPolicy::class,
            JobRequisition::class => JobRequisitionPolicy::class,
            Onboarding::class => OnboardingPolicy::class,
            TrainingCategory::class => TrainingCategoryPolicy::class,
            Separation::class => SeparationPolicy::class,
            DocumentCategory::class => DocumentCategoryPolicy::class,
            EmployeeDocument::class => EmployeeDocumentPolicy::class,
            Trainer::class => TrainerPolicy::class,
            TrainingProgram::class => TrainingProgramPolicy::class,
            TrainingEnrollment::class => TrainingEnrollmentPolicy::class,
        ] as $model => $policy) {
            Gate::policy($model, $policy);
        }

        RateLimiter::for('hrms', fn (Request $request): Limit => Limit::perMinute(240)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('hrms-export', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->getKey() ?: $request->ip()));

        Route::middleware(['api', 'auth:sanctum', 'active', 'throttle:hrms'])
            ->prefix('api/v1/hrms')
            ->name('api.v1.hrms.')
            ->group(__DIR__.'/../routes/api.php');
    }
}
