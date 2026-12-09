<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImprovementPlanCloseRequest extends FormRequest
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
            'outcome' => ['required', Rule::in(['completed', 'cancelled', 'extended'])],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
            'end_date' => ['nullable', 'date'],
        ];
    }
}
