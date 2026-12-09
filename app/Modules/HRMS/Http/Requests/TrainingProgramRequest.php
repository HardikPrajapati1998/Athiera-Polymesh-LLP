<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Models\TrainingProgram;
use Illuminate\Validation\Rule;

class TrainingProgramRequest extends HrmsFormRequest
{
    protected function modelClass(): string
    {
        return TrainingProgram::class;
    }

    protected function routeParameter(): string
    {
        return 'trainingProgram';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->requiredOrSometimes();

        return [
            'company_id' => [$required, 'integer', Rule::exists('hrms_companies', 'id')->whereNull('deleted_at')],
            'category_id' => [$required, 'integer', Rule::exists('hrms_training_categories', 'id')->whereNull('deleted_at')],
            'trainer_id' => ['nullable', 'integer', Rule::exists('hrms_trainers', 'id')->whereNull('deleted_at')],
            'title' => [$required, 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'mode' => ['sometimes', Rule::in(['classroom', 'online', 'hybrid'])],
            'location' => ['nullable', 'string', 'max:200'],
            'start_date' => [$required, 'date'],
            'end_date' => [$required, 'date'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_mandatory' => ['sometimes', 'boolean'],
            'issues_certificate' => ['sometimes', 'boolean'],
        ];
    }
}
