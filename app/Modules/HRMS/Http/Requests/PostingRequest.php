<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\JobPosting;
use Illuminate\Validation\Rule;

class PostingRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return JobPosting::class;
    }

    protected function routeParameter(): string
    {
        return 'posting';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'requisition_id' => [$required, 'integer', Rule::exists('hrms_job_requisitions', 'id')->whereNull('deleted_at')],
            'title' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:150'],
            'channel' => ['nullable', 'string', 'max:60'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
