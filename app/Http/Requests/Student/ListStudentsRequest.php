<?php

namespace App\Http\Requests\Student;

use App\Enums\UserStatus;
use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListStudentsRequest extends BaseFormRequest
{
    /**
     * Only admins may list students (checked before validation).
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewStudents', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(UserStatus::class)],
        ];
    }
}
