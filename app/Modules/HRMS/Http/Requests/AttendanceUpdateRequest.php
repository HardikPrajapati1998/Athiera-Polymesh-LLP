<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceUpdateRequest extends FormRequest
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
            'check_in_at' => ['sometimes', 'date'],
            'check_out_at' => ['sometimes', 'nullable', 'date'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
