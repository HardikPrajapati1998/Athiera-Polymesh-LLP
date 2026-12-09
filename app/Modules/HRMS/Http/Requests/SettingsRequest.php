<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermissionTo('hrms.settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'values' => ['sometimes', 'array'],
            'templates' => ['sometimes', 'array'],
            'templates.*.title' => ['nullable', 'string', 'max:150'],
            'templates.*.message' => ['nullable', 'string', 'max:500'],
        ];
    }
}
