<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\Candidate;
use Illuminate\Validation\Rule;

class CandidateRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return Candidate::class;
    }

    protected function routeParameter(): string
    {
        return 'candidate';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'requisition_id' => [$required, 'integer', Rule::exists('hrms_job_requisitions', 'id')->whereNull('deleted_at')],
            'posting_id' => ['nullable', 'integer', Rule::exists('hrms_job_postings', 'id')->whereNull('deleted_at')],
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'email' => [$required, 'email', 'max:190'],
            'mobile' => [$required, 'string', 'max:30', 'regex:/^[0-9+\-()\s.]{6,30}$/'],
            'source' => ['nullable', 'string', 'max:60'],
            'current_company' => ['nullable', 'string', 'max:150'],
            'current_designation' => ['nullable', 'string', 'max:150'],
            'total_experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
