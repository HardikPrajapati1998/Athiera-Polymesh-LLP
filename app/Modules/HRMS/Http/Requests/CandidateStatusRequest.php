<?php

namespace App\Modules\HRMS\Http\Requests;

use App\Modules\HRMS\Enums\CandidateStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CandidateStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(CandidateStatus::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
