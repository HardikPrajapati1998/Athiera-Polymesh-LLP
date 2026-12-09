<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionRequest extends FormRequest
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
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'requested_check_in' => ['required', 'date'],
            'requested_check_out' => ['nullable', 'date', 'after:requested_check_in'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
