<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\InterviewMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'round_name' => [$required, 'string', 'max:80'],
            'mode' => [$required, Rule::enum(InterviewMode::class)],
            'scheduled_at' => [$required, 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'between:15,480'],
            'location' => ['nullable', 'string', 'max:255'],
            'interviewer_id' => ['nullable', 'integer', Rule::exists('hrms_employees', 'id')->whereNull('deleted_at')],
        ];
    }
}
