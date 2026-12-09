<?php

namespace App\Http\Requests\Access;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePermissionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('permission')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'module' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:100'],
            'module_id' => ['sometimes', 'required', 'integer', Rule::exists('modules', 'id')->where('is_active', true)],
            'parent_permission_id' => ['sometimes', 'nullable', 'integer', Rule::exists('permissions', 'id')->where('is_active', true)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
