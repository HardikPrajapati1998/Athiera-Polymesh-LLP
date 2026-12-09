<?php

use App\Modules\HRMS\Http\Controllers\Api\AttendanceController;
use App\Modules\HRMS\Http\Controllers\Api\AttendanceCorrectionController;
use App\Modules\HRMS\Http\Controllers\Api\BranchController;
use App\Modules\HRMS\Http\Controllers\Api\CandidateController;
use App\Modules\HRMS\Http\Controllers\Api\CompanyController;
use App\Modules\HRMS\Http\Controllers\Api\DashboardController;
use App\Modules\HRMS\Http\Controllers\Api\DepartmentController;
use App\Modules\HRMS\Http\Controllers\Api\DesignationController;
use App\Modules\HRMS\Http\Controllers\Api\DocumentCategoryController;
use App\Modules\HRMS\Http\Controllers\Api\DocumentController;
use App\Modules\HRMS\Http\Controllers\Api\EmployeeController;
use App\Modules\HRMS\Http\Controllers\Api\EmployeeDocumentController;
use App\Modules\HRMS\Http\Controllers\Api\EmployeeGradeController;
use App\Modules\HRMS\Http\Controllers\Api\EmployeeSalaryController;
use App\Modules\HRMS\Http\Controllers\Api\ExpenseCategoryController;
use App\Modules\HRMS\Http\Controllers\Api\ExpenseController;
use App\Modules\HRMS\Http\Controllers\Api\FeedbackController;
use App\Modules\HRMS\Http\Controllers\Api\GoalController;
use App\Modules\HRMS\Http\Controllers\Api\HolidayController;
use App\Modules\HRMS\Http\Controllers\Api\InterviewController;
use App\Modules\HRMS\Http\Controllers\Api\KpiController;
use App\Modules\HRMS\Http\Controllers\Api\LeaveApplicationController;
use App\Modules\HRMS\Http\Controllers\Api\LeaveBalanceController;
use App\Modules\HRMS\Http\Controllers\Api\LeavePolicyController;
use App\Modules\HRMS\Http\Controllers\Api\LeaveTypeController;
use App\Modules\HRMS\Http\Controllers\Api\OfferController;
use App\Modules\HRMS\Http\Controllers\Api\OnboardingController;
use App\Modules\HRMS\Http\Controllers\Api\PayrollAdjustmentController;
use App\Modules\HRMS\Http\Controllers\Api\PayrollRunController;
use App\Modules\HRMS\Http\Controllers\Api\PayslipController;
use App\Modules\HRMS\Http\Controllers\Api\PostingController;
use App\Modules\HRMS\Http\Controllers\Api\RatingScaleController;
use App\Modules\HRMS\Http\Controllers\Api\ReportController;
use App\Modules\HRMS\Http\Controllers\Api\RequisitionController;
use App\Modules\HRMS\Http\Controllers\Api\ReviewController;
use App\Modules\HRMS\Http\Controllers\Api\ReviewCycleController;
use App\Modules\HRMS\Http\Controllers\Api\RosterController;
use App\Modules\HRMS\Http\Controllers\Api\SalaryAdvanceController;
use App\Modules\HRMS\Http\Controllers\Api\SalaryComponentController;
use App\Modules\HRMS\Http\Controllers\Api\SeparationController;
use App\Modules\HRMS\Http\Controllers\Api\SettingsController;
use App\Modules\HRMS\Http\Controllers\Api\ShiftAssignmentController;
use App\Modules\HRMS\Http\Controllers\Api\ShiftCalendarController;
use App\Modules\HRMS\Http\Controllers\Api\ShiftController;
use App\Modules\HRMS\Http\Controllers\Api\ShiftRequestController;
use App\Modules\HRMS\Http\Controllers\Api\StatutoryPolicyController;
use App\Modules\HRMS\Http\Controllers\Api\TrainerController;
use App\Modules\HRMS\Http\Controllers\Api\TrainingCategoryController;
use App\Modules\HRMS\Http\Controllers\Api\TrainingEnrollmentController;
use App\Modules\HRMS\Http\Controllers\Api\TrainingProgramController;
use App\Modules\HRMS\Http\Controllers\Api\UserScopeController;
use Illuminate\Support\Facades\Route;

Route::post('companies/{company}/logo', [CompanyController::class, 'storeLogo'])->name('companies.logo.store');
Route::get('companies/{company}/logo', [CompanyController::class, 'logo'])->name('companies.logo');
Route::apiResource('companies', CompanyController::class);
Route::apiResource('branches', BranchController::class);
Route::apiResource('departments', DepartmentController::class);
Route::apiResource('designations', DesignationController::class);
Route::apiResource('grades', EmployeeGradeController::class);

Route::get('employees/me', [EmployeeController::class, 'me'])->name('employees.me');
Route::get('employees/hierarchy', [EmployeeController::class, 'hierarchy'])->name('employees.hierarchy');
Route::get('employees/export', [EmployeeController::class, 'export'])->middleware('throttle:hrms-export')->name('employees.export');
Route::post('employees/bulk', [EmployeeController::class, 'bulk'])->name('employees.bulk');
Route::post('employees/{employee}/create-login', [EmployeeController::class, 'createLogin'])->name('employees.create-login');
Route::post('employees/{employee}/photo', [EmployeeController::class, 'storePhoto'])->name('employees.photo.store');
Route::get('employees/{employee}/photo', [EmployeeController::class, 'photo'])->name('employees.photo');
Route::get('employees/{employee}/history', [EmployeeController::class, 'history'])->name('employees.history');
Route::get('employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])->name('employees.documents.index');
Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
Route::get('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'download'])->name('employees.documents.download');
Route::delete('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('employees.documents.destroy');
Route::apiResource('employees', EmployeeController::class);

Route::get('settings/user-scopes/{user}', [UserScopeController::class, 'show'])->name('settings.user-scopes.show');
Route::put('settings/user-scopes/{user}', [UserScopeController::class, 'update'])->name('settings.user-scopes.update');

Route::prefix('recruitment')->name('recruitment.')->group(function (): void {
    foreach (['submit', 'approve', 'reject', 'close'] as $action) {
        Route::post("requisitions/{requisition}/{$action}", [RequisitionController::class, $action])->name("requisitions.{$action}");
    }
    Route::apiResource('requisitions', RequisitionController::class);
    Route::post('postings/{posting}/publish', [PostingController::class, 'publish'])->name('postings.publish');
    Route::post('postings/{posting}/close', [PostingController::class, 'close'])->name('postings.close');
    Route::apiResource('postings', PostingController::class);
    Route::get('interviews', [InterviewController::class, 'index'])->name('interviews.index');
    Route::put('interviews/{interview}', [InterviewController::class, 'update'])->name('interviews.update');
    Route::delete('interviews/{interview}', [InterviewController::class, 'destroy'])->name('interviews.destroy');
    Route::post('interviews/{interview}/feedback', [InterviewController::class, 'feedback'])->name('interviews.feedback');
    Route::get('offers', [OfferController::class, 'index'])->name('offers.index');
    Route::put('offers/{offer}', [OfferController::class, 'update'])->name('offers.update');
    Route::post('offers/{offer}/{action}', [OfferController::class, 'transition'])->name('offers.transition');
});

Route::post('candidates/{candidate}/status', [CandidateController::class, 'status'])->name('candidates.status');
Route::get('candidates/{candidate}/history', [CandidateController::class, 'history'])->name('candidates.history');
Route::post('candidates/{candidate}/resume', [CandidateController::class, 'storeResume'])->name('candidates.resume.store');
Route::get('candidates/{candidate}/resume', [CandidateController::class, 'resume'])->name('candidates.resume');
Route::post('candidates/{candidate}/convert', [CandidateController::class, 'convert'])->name('candidates.convert');
Route::post('candidates/{candidate}/interviews', [InterviewController::class, 'store'])->name('candidates.interviews.store');
Route::post('candidates/{candidate}/offers', [OfferController::class, 'store'])->name('candidates.offers.store');
Route::get('candidates/export', [CandidateController::class, 'export'])->middleware('throttle:hrms-export')->name('candidates.export');
Route::apiResource('candidates', CandidateController::class);

Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
Route::get('onboarding/{onboarding}', [OnboardingController::class, 'show'])->name('onboarding.show');
Route::patch('onboarding/tasks/{task}', [OnboardingController::class, 'updateTask'])->name('onboarding.tasks.update');

Route::get('attendance/today', [AttendanceController::class, 'today'])->name('attendance.today');
Route::get('attendance/summary', [AttendanceController::class, 'summary'])->name('attendance.summary');
Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
Route::post('attendance/{attendance}/approve', [AttendanceController::class, 'approve'])->name('attendance.approve');
Route::post('attendance/{attendance}/reject', [AttendanceController::class, 'reject'])->name('attendance.reject');
Route::get('attendance/{attendance}/logs', [AttendanceController::class, 'logs'])->name('attendance.logs');
Route::get('attendance/export', [AttendanceController::class, 'export'])->middleware('throttle:hrms-export')->name('attendance.export');
Route::apiResource('attendance', AttendanceController::class)->only(['index', 'store', 'update', 'destroy']);

Route::get('attendance-corrections', [AttendanceCorrectionController::class, 'index'])->name('attendance-corrections.index');
Route::post('attendance-corrections', [AttendanceCorrectionController::class, 'store'])->name('attendance-corrections.store');
Route::post('attendance-corrections/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])->name('attendance-corrections.approve');
Route::post('attendance-corrections/{correction}/reject', [AttendanceCorrectionController::class, 'reject'])->name('attendance-corrections.reject');

Route::apiResource('holidays', HolidayController::class);
Route::apiResource('shifts', ShiftController::class);

Route::apiResource('leave-types', LeaveTypeController::class)->parameters(['leave-types' => 'leaveType']);
Route::apiResource('leave-policies', LeavePolicyController::class)->parameters(['leave-policies' => 'leavePolicy']);
Route::get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
Route::get('leave-balances/transactions', [LeaveBalanceController::class, 'transactions'])->name('leave-balances.transactions');
Route::post('leave-balances/allocate', [LeaveBalanceController::class, 'allocate'])->name('leave-balances.allocate');
Route::post('leave-balances/adjust', [LeaveBalanceController::class, 'adjust'])->name('leave-balances.adjust');
Route::get('leave-applications/calendar', [LeaveApplicationController::class, 'calendar'])->name('leave-applications.calendar');
Route::post('leave-applications/{application}/approve', [LeaveApplicationController::class, 'approve'])->name('leave-applications.approve');
Route::post('leave-applications/{application}/reject', [LeaveApplicationController::class, 'reject'])->name('leave-applications.reject');
Route::post('leave-applications/{application}/cancel', [LeaveApplicationController::class, 'cancel'])->name('leave-applications.cancel');
Route::post('leave-applications/{application}/attachments', [LeaveApplicationController::class, 'addAttachment'])->name('leave-applications.attachments.store');
Route::get('leave-applications/{application}/attachments/{attachment}', [LeaveApplicationController::class, 'attachment'])->name('leave-applications.attachments.download');
Route::delete('leave-applications/{application}/attachments/{attachment}', [LeaveApplicationController::class, 'removeAttachment'])->name('leave-applications.attachments.destroy');
Route::apiResource('leave-applications', LeaveApplicationController::class)->only(['index', 'store', 'show'])->parameters(['leave-applications' => 'application']);

Route::get('shift-calendar', ShiftCalendarController::class)->name('shift-calendar');
Route::post('shift-assignments/bulk', [ShiftAssignmentController::class, 'bulk'])->name('shift-assignments.bulk');
Route::apiResource('shift-assignments', ShiftAssignmentController::class)->only(['index', 'store', 'destroy'])->parameters(['shift-assignments' => 'assignment']);
Route::post('rosters/bulk', [RosterController::class, 'bulk'])->name('rosters.bulk');
Route::post('rosters/approve', [RosterController::class, 'approveMany'])->name('rosters.approve-many');
Route::post('rosters/{roster}/approve', [RosterController::class, 'approve'])->name('rosters.approve');
Route::post('rosters/{roster}/reject', [RosterController::class, 'reject'])->name('rosters.reject');
Route::apiResource('rosters', RosterController::class)->only(['index', 'destroy']);
Route::post('shift-requests/{shiftRequest}/approve', [ShiftRequestController::class, 'approve'])->name('shift-requests.approve');
Route::post('shift-requests/{shiftRequest}/reject', [ShiftRequestController::class, 'reject'])->name('shift-requests.reject');
Route::post('shift-requests/{shiftRequest}/cancel', [ShiftRequestController::class, 'cancel'])->name('shift-requests.cancel');
Route::apiResource('shift-requests', ShiftRequestController::class)->only(['index', 'store'])->parameters(['shift-requests' => 'shiftRequest']);

Route::apiResource('salary-components', SalaryComponentController::class)->parameters(['salary-components' => 'salaryComponent']);
Route::apiResource('statutory-policies', StatutoryPolicyController::class)->parameters(['statutory-policies' => 'statutoryPolicy']);
Route::apiResource('employee-salaries', EmployeeSalaryController::class)->only(['index', 'store']);
Route::apiResource('payroll-adjustments', PayrollAdjustmentController::class)->only(['index', 'store', 'destroy'])->parameters(['payroll-adjustments' => 'adjustment']);
Route::get('salary-advances', [SalaryAdvanceController::class, 'index'])->name('salary-advances.index');
Route::post('salary-advances', [SalaryAdvanceController::class, 'store'])->name('salary-advances.store');
Route::post('salary-advances/{advance}/close', [SalaryAdvanceController::class, 'close'])->name('salary-advances.close');
Route::patch('payroll-items/{item}/adjust', [PayrollRunController::class, 'adjustItem'])->name('payroll-items.adjust');
Route::get('payroll-runs/{run}/items', [PayrollRunController::class, 'items'])->name('payroll-runs.items');
Route::get('payroll-runs/{run}/bank-statement', [PayrollRunController::class, 'bankStatement'])->name('payroll-runs.bank-statement');
foreach (['calculate', 'validate' => 'validateRun', 'review', 'approve', 'reopen', 'process', 'lock'] as $uri => $action) {
    Route::post('payroll-runs/{run}/'.(is_int($uri) ? $action : $uri), [PayrollRunController::class, $action])->name('payroll-runs.'.(is_int($uri) ? $action : $uri));
}
Route::apiResource('payroll-runs', PayrollRunController::class)->only(['index', 'store', 'show', 'destroy'])->parameters(['payroll-runs' => 'run']);
Route::get('payslips', [PayslipController::class, 'index'])->name('payslips.index');
Route::get('payslips/{payslip}/download', [PayslipController::class, 'download'])->name('payslips.download');

Route::apiResource('expense-categories', ExpenseCategoryController::class)->parameters(['expense-categories' => 'expenseCategory']);
Route::get('expenses/payments', [ExpenseController::class, 'payments'])->name('expenses.payments');
Route::get('expenses/export', [ExpenseController::class, 'export'])->middleware('throttle:hrms-export')->name('expenses.export');
Route::post('expenses/{expense}/receipts', [ExpenseController::class, 'addReceipt'])->name('expenses.receipts.store');
Route::get('expenses/{expense}/receipts/{receipt}', [ExpenseController::class, 'receipt'])->name('expenses.receipts.download');
Route::delete('expenses/{expense}/receipts/{receipt}', [ExpenseController::class, 'removeReceipt'])->name('expenses.receipts.destroy');
foreach (['submit', 'approve', 'reject', 'cancel', 'pay'] as $action) {
    Route::post('expenses/{expense}/'.$action, [ExpenseController::class, $action])->name('expenses.'.$action);
}
Route::apiResource('expenses', ExpenseController::class);

Route::apiResource('rating-scales', RatingScaleController::class)->parameters(['rating-scales' => 'ratingScale']);
Route::apiResource('kpis', KpiController::class);
Route::post('review-cycles/{reviewCycle}/launch', [ReviewCycleController::class, 'launch'])->name('review-cycles.launch');
Route::post('review-cycles/{reviewCycle}/close', [ReviewCycleController::class, 'close'])->name('review-cycles.close');
Route::apiResource('review-cycles', ReviewCycleController::class)->parameters(['review-cycles' => 'reviewCycle']);
Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
Route::get('reviews/{review}', [ReviewController::class, 'show'])->name('reviews.show');
Route::put('reviews/{review}/self', [ReviewController::class, 'saveSelf'])->name('reviews.self');
Route::put('reviews/{review}/manager', [ReviewController::class, 'saveManager'])->name('reviews.manager');
Route::post('reviews/{review}/approve', [ReviewController::class, 'approve'])->name('reviews.approve');
Route::post('reviews/{review}/return', [ReviewController::class, 'return'])->name('reviews.return');
Route::post('goals/{goal}/progress', [GoalController::class, 'progress'])->name('goals.progress');
Route::post('goals/{goal}/approve', [GoalController::class, 'approve'])->name('goals.approve');
Route::post('goals/{goal}/reject', [GoalController::class, 'reject'])->name('goals.reject');
Route::apiResource('goals', GoalController::class)->only(['index', 'store', 'update', 'destroy']);
Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
Route::post('feedback', [FeedbackController::class, 'store'])->name('feedback.store');
Route::get('improvement-plans', [FeedbackController::class, 'plans'])->name('improvement-plans.index');
Route::post('improvement-plans', [FeedbackController::class, 'storePlan'])->name('improvement-plans.store');
Route::post('improvement-plans/{plan}/close', [FeedbackController::class, 'closePlan'])->name('improvement-plans.close');

Route::apiResource('training-categories', TrainingCategoryController::class)->parameters(['training-categories' => 'trainingCategory']);
Route::apiResource('trainers', TrainerController::class);
Route::get('training-programs/calendar', [TrainingProgramController::class, 'calendar'])->name('training-programs.calendar');
foreach (['publish', 'complete', 'cancel'] as $action) {
    Route::post('training-programs/{trainingProgram}/'.$action, [TrainingProgramController::class, $action])->name('training-programs.'.$action);
}
Route::get('training-programs/{trainingProgram}/attendance', [TrainingProgramController::class, 'attendance'])->name('training-programs.attendance');
Route::put('training-programs/{trainingProgram}/attendance', [TrainingProgramController::class, 'markAttendance'])->name('training-programs.attendance.store');
Route::get('training-programs/{trainingProgram}/feedback', [TrainingProgramController::class, 'feedback'])->name('training-programs.feedback');
Route::apiResource('training-programs', TrainingProgramController::class)->parameters(['training-programs' => 'trainingProgram']);
Route::get('training-enrollments', [TrainingEnrollmentController::class, 'index'])->name('training-enrollments.index');
Route::post('training-enrollments', [TrainingEnrollmentController::class, 'store'])->name('training-enrollments.store');
foreach (['cancel', 'complete', 'feedback'] as $action) {
    Route::post('training-enrollments/{enrollment}/'.$action, [TrainingEnrollmentController::class, $action])->name('training-enrollments.'.$action);
}
Route::get('training-enrollments/{enrollment}/certificate', [TrainingEnrollmentController::class, 'certificate'])->name('training-enrollments.certificate');

Route::apiResource('document-categories', DocumentCategoryController::class)->parameters(['document-categories' => 'documentCategory']);
Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
Route::get('documents/{employeeDocument}/history', [DocumentController::class, 'history'])->name('documents.history');
foreach (['verify', 'reject', 'renew'] as $action) {
    Route::post('documents/{employeeDocument}/'.$action, [DocumentController::class, $action])->name('documents.'.$action);
}

Route::get('separations', [SeparationController::class, 'index'])->name('separations.index');
Route::post('separations', [SeparationController::class, 'store'])->name('separations.store');
Route::get('separations/{separation}', [SeparationController::class, 'show'])->name('separations.show');
foreach (['approve', 'reject', 'withdraw', 'complete', 'calculate', 'clear'] as $action) {
    Route::post('separations/{separation}/'.$action, [SeparationController::class, $action])->name('separations.'.$action);
}
Route::post('separations/{separation}/exit-interview', [SeparationController::class, 'exitInterview'])->name('separations.exit-interview');
Route::post('separations/{separation}/approve-settlement', [SeparationController::class, 'approveSettlement'])->name('separations.approve-settlement');
Route::post('separations/{separation}/assets', [SeparationController::class, 'addAsset'])->name('separations.assets.store');
Route::put('separations/{separation}/assets/{asset}', [SeparationController::class, 'updateAsset'])->name('separations.assets.update');
Route::post('separations/{separation}/settlement-items', [SeparationController::class, 'addItem'])->name('separations.items.store');
Route::delete('separations/{separation}/settlement-items/{item}', [SeparationController::class, 'removeItem'])->name('separations.items.destroy');
Route::get('separations/{separation}/letters/{type}', [SeparationController::class, 'letter'])->name('separations.letter');

Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('reports/{key}/export', [ReportController::class, 'export'])->middleware('throttle:hrms-export')->name('reports.export');
Route::get('reports/{key}', [ReportController::class, 'show'])->name('reports.show');

Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
Route::put('settings/sequences/{key}', [SettingsController::class, 'updateSequence'])->name('settings.sequences.update');
