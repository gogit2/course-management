<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\ListStudentsRequest;
use App\Http\Resources\StudentResource;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    use ApiResponseTrait;

    /**
     * List students, optionally filtered by approval status.
     */
    public function index(ListStudentsRequest $request)
    {
        $students = User::query()
            ->students()
            ->when($request->validated('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(10)
            ->through(fn (User $student) => new StudentResource($student));

        return $this->successResponse($students, 'Students retrieved successfully');
    }

    /**
     * Approve a student so they can access published courses.
     */
    public function approve(Request $request, $id)
    {
        if ($request->user()->cannot('approve', User::class)) {
            return $this->errorResponse('This action is unauthorized.', 403);
        }

        $student = User::query()->students()->find($id);

        if (! $student) {
            return $this->notFoundResponse('Student', $id);
        }

        $student->approve();

        return $this->successResponse(new StudentResource($student), 'Student approved successfully.');
    }
}
