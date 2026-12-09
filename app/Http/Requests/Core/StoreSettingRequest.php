<?php

namespace App\Http\Requests\Core;

use App\Models\ErpSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSettingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $settingKey = $this->route('settingKey');

        if (is_string($settingKey)) {
            $this->merge(['key' => $settingKey]);
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings', ErpSetting::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $valueType = $this->input('value_type');

        return [
            'key' => ['required', 'regex:/^[a-z][a-z0-9._-]*$/', 'max:160'],
            'value' => [
                'required',
                'string',
                'max:65535',
                ...match ($valueType) {
                    'integer' => ['integer'],
                    'boolean' => ['boolean'],
                    'json' => ['json'],
                    default => [],
                },
            ],
            'value_type' => ['required', 'in:string,integer,boolean,json'],
            'is_encrypted' => ['required', 'boolean'],
            'is_public' => ['required', 'boolean'],
        ];
    }
}
