<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for combined create/update requests: POST requires fields, PUT/PATCH accepts partial updates.
 */
abstract class HrmsFormRequest extends FormRequest
{
    /** @return class-string */
    abstract protected function modelClass(): string;

    abstract protected function routeParameter(): string;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $this->isMethod('POST')
            ? $user->can('create', $this->modelClass())
            : $user->can('update', $this->route($this->routeParameter()));
    }

    protected function requiredOrSometimes(): string
    {
        return $this->isMethod('POST') ? 'required' : 'sometimes';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
