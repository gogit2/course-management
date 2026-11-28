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
     * Only admins can create courses.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Only admins can update courses (any course, regardless of who created it).
     */
    public function update(User $user, Course $course): bool
    {
        return $user->isAdmin();
    }

    /**
     * Only admins can delete courses (any course, regardless of who created it).
     */
    public function delete(User $user, Course $course): bool
    {
        return $user->isAdmin();
    }
}
