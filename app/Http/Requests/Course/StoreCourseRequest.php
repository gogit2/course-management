<?php

namespace App\Http\Requests\Course;

use App\Http\Requests\BaseFormRequest;
use App\Models\Course;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreCourseRequest extends BaseFormRequest
{
    /**
     * Only admins may create courses (checked before validation).
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Course::class);
    }

    protected function authorizationMessage(): string
    {
        return 'You are not allowed to create courses';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'is_published' => 'boolean',
        ];
    }
}
