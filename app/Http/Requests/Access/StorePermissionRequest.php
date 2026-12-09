<?php

namespace App\Http\Requests\Access;

use App\Models\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Permission::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'regex:/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/', 'max:160', 'unique:permissions,code'],
            'module' => ['required_without:module_id', 'alpha_dash:ascii', 'max:100'],
            'module_id' => ['required_without:module', 'integer', Rule::exists('modules', 'id')->where('is_active', true)],
            'parent_permission_id' => ['nullable', 'integer', Rule::exists('permissions', 'id')->where('is_active', true)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
