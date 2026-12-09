<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExitInterviewRequest extends FormRequest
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
        return [
            'conducted_on' => ['required', 'date', 'before_or_equal:today'],
            'primary_reason' => ['required', 'string', 'max:255'],
            'would_rehire' => ['required', 'boolean'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
