<?php

namespace App\Http\Requests\Access;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CloneRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return ($this->user()?->can('create', Role::class) ?? false)
            && ($this->user()?->can('view', $this->route('role')) ?? false);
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
            'slug' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:120', 'unique:roles,slug'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
