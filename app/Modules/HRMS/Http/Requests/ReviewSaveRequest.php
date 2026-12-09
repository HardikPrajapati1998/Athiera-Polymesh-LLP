<?php

namespace App\Modules\HRMS\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewSaveRequest extends FormRequest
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
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.id' => ['required', 'integer'],
            'items.*.rating' => ['nullable', 'integer'],
            'items.*.comment' => ['nullable', 'string', 'max:1000'],
            'overall_rating' => ['nullable', 'integer'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'submit' => ['sometimes', 'boolean'],
        ];
    }
}
