<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SequenceRequest extends FormRequest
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
            'prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9_-]*$/'],
            'padding' => ['sometimes', 'integer', 'between:1,10'],
            'next_number' => ['sometimes', 'integer', 'min:1', 'max:999999999'],
        ];
    }
}
