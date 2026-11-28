<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Only admins can view the list of students.
     */
    public function viewStudents(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Only admins can approve students.
     */
    public function approve(User $user): bool
    {
        return $user->isAdmin();
    }
}
