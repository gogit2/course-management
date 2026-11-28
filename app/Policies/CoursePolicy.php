<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    /**
     * Admins and approved students can list courses.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isApproved();
    }

    /**
     * Admins can view any course; approved students only published ones.
     */
    public function view(User $user, Course $course): bool
    {
        return $user->isAdmin() || ($user->isApproved() && $course->is_published);
    }

    /**
     * Only the course owner can update it.
     */
    public function update(User $user, Course $course): bool
    {
        return $user->id === $course->user_id;
    }

    /**
     * Only the course owner can delete it.
     */
    public function delete(User $user, Course $course): bool
    {
        return $user->id === $course->user_id;
    }
}
