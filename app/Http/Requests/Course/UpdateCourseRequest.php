<?php

namespace App\Http\Requests\Course;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class UpdateCourseRequest extends BaseFormRequest
{
    /**
     * Only admins may update courses; same rule as CoursePolicy::update for every course,
     * checked here so students get 403 before validation or the course lookup.
     */
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    protected function authorizationMessage(): string
    {
        return 'You are not allowed to update this course';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'price' => 'sometimes|required|numeric|min:0',
            'is_published' => 'sometimes|boolean',
        ];
    }
}
