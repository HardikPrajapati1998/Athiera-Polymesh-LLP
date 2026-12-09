<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Enums\CandidateStatus;
use App\Modules\HRMS\Enums\RequisitionStatus;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateOffer;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\EmployeeDocument;
use App\Modules\HRMS\Models\JobRequisition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a selected candidate into an employee exactly once and starts onboarding.
 */
class CandidateConversionService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private EmployeeService $employees,
        private CandidateService $candidates,
        private OnboardingService $onboarding,
    ) {}

    /**
     * @param  array<string, mixed>  $extra
     * @return array{candidate: Candidate, employee: Employee}
     */
    public function convert(Candidate $candidate, array $extra, User $actor): array
    {
        return DB::transaction(function () use ($candidate, $extra, $actor): array {
            $locked = Candidate::query()->lockForUpdate()->findOrFail($candidate->getKey());
            $requisition = JobRequisition::query()->lockForUpdate()->findOrFail($locked->requisition_id);

            if ($locked->employee_id !== null || $locked->status === CandidateStatus::Hired->value) {
                throw ValidationException::withMessages(['candidate' => 'This candidate has already been converted to an employee.']);
            }

            if (! in_array($locked->status, [CandidateStatus::Selected->value, CandidateStatus::Offered->value], true)) {
                throw ValidationException::withMessages(['candidate' => 'Only selected or offered candidates can be converted to employees.']);
            }

            $offer = $this->acceptedOffer($locked);

            if ($requisition->candidates()->where('status', CandidateStatus::Hired->value)->count() >= $requisition->vacancies) {
                throw ValidationException::withMessages(['candidate' => 'All vacancies of this requisition are already filled.']);
            }

            $data = [
                'first_name' => $locked->first_name,
                'last_name' => $locked->last_name,
                'mobile' => $locked->mobile,
                'personal_email' => $locked->email,
                'company_id' => $locked->company_id,
                'branch_id' => $offer?->branch_id ?? $extra['branch_id'] ?? $requisition->branch_id,
                'department_id' => $offer?->department_id ?? $requisition->department_id,
                'designation_id' => $offer?->designation_id ?? $requisition->designation_id,
                'grade_id' => $offer?->grade_id,
                'employment_type' => $offer?->employment_type ?? $requisition->employment_type,
                'joining_date' => ($offer?->joining_date?->toDateString()) ?? $extra['joining_date'] ?? null,
                'gender' => $extra['gender'],
                'date_of_birth' => $extra['date_of_birth'],
                'email' => $extra['email'] ?? null,
                'reporting_manager_id' => $extra['reporting_manager_id'] ?? null,
            ];

            if (blank($data['branch_id']) || blank($data['joining_date'])) {
                throw ValidationException::withMessages(['joining_date' => 'A branch and joining date are required (set them on the offer or in this form).']);
            }

            $employee = $this->employees->create($data, $actor);
            $from = $locked->status;
            $locked->update(['employee_id' => $employee->getKey(), 'status' => CandidateStatus::Hired->value]);
            $this->candidates->recordHistory($locked, $from, CandidateStatus::Hired->value, 'Converted to employee '.$employee->employee_code, $actor);

            if ($locked->resume_document_id !== null) {
                EmployeeDocument::query()->create(['employee_id' => $employee->getKey(), 'document_id' => $locked->resume_document_id, 'category' => 'resume', 'title' => 'Resume (recruitment)']);
            }

            if ($requisition->candidates()->where('status', CandidateStatus::Hired->value)->count() >= $requisition->vacancies) {
                $requisition->update(['status' => RequisitionStatus::Closed->value]);
            }

            $this->onboarding->start($employee, $locked, $actor);
            $this->auditLogger->record($actor, 'hrms.candidate.converted', $locked, ['status' => $from], ['status' => 'hired', 'employee_id' => $employee->getKey()]);

            return ['candidate' => $this->candidates->show($locked), 'employee' => $employee];
        });
    }

    private function acceptedOffer(Candidate $candidate): ?CandidateOffer
    {
        $offers = $candidate->offers()->whereNotIn('status', ['declined', 'withdrawn'])->get();

        if ($offers->isEmpty()) {
            return null;
        }

        $accepted = $offers->firstWhere('status', 'accepted');

        if ($accepted === null) {
            throw ValidationException::withMessages(['candidate' => 'The candidate must accept the offer before being converted.']);
        }

        return $accepted;
    }
}
