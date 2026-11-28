<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Course\StoreCourseRequest;
use App\Http\Requests\Course\UpdateCourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    use ApiResponseTrait;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->user()->cannot('viewAny', Course::class)) {
            return $this->errorResponse('You are not allowed to view courses', 403);
        }

        $courses = Course::query()
            ->visibleTo($request->user())
            ->latest()
            ->paginate(10)
            ->through(fn (Course $course) => new CourseResource($course));

        return $this->successResponse($courses, 'Courses retrieved successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCourseRequest $request)
    {
        $course = $request->user()->courses()->create($request->validated());

        return $this->successResponse(new CourseResource($course), 'Course created successfully', 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        $course = $this->findCourse($id, $request->user());

        // Second layer behind visibleTo(): a hidden course is reported as missing, not forbidden.
        if ($request->user()->cannot('view', $course)) {
            return $this->notFoundResponse('Course', $id);
        }

        return $this->successResponse(new CourseResource($course), 'Course retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCourseRequest $request, $id)
    {
        $course = $this->findCourse($id, $request->user());

        if ($request->user()->cannot('update', $course)) {
            return $this->errorResponse('You are not allowed to update this course', 403);
        }

        $course->update($request->validated());

        return $this->successResponse(new CourseResource($course), 'Course updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id)
    {
        $course = $this->findCourse($id, $request->user());

        if ($request->user()->cannot('delete', $course)) {
            return $this->errorResponse('You are not allowed to delete this course', 403);
        }

        $course->delete();

        return $this->successResponse(null, 'Course deleted successfully');
    }

    /**
     * Find a course the user is allowed to see, or abort with a 404 in the API shape.
     */
    private function findCourse($id, User $user): Course
    {
        $course = Course::query()->visibleTo($user)->find($id);

        if (! $course) {
            abort(
                $this->notFoundResponse('Course', $id)
            );
        }

        return $course;
    }
}
