<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageDocuments', $this->route('employee')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
            'category' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/i'],
            'title' => ['nullable', 'string', 'max:150'],
            'expiry_date' => ['nullable', 'date', 'after:today'],
        ];
    }
}
