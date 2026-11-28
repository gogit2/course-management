<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Policies\CoursePolicy;
use Tests\TestCase;

/**
 * Allow and deny cases for every CoursePolicy rule (constitution principle II).
 */
class CoursePolicyTest extends TestCase
{
    private CoursePolicy $policy;

    private User $admin;

    private User $student;

    private User $pending;

    private Course $published;

    private Course $unpublished;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new CoursePolicy;
        $this->admin = User::factory()->admin()->make();
        $this->student = User::factory()->make();
        $this->pending = User::factory()->pending()->make();
        $this->published = Course::factory()->make(['user_id' => 1, 'is_published' => true]);
        $this->unpublished = Course::factory()->make(['user_id' => 1, 'is_published' => false]);
    }

    public function test_view_any(): void
    {
        $this->assertTrue($this->policy->viewAny($this->admin));
        $this->assertTrue($this->policy->viewAny($this->student));
        $this->assertFalse($this->policy->viewAny($this->pending));
    }

    public function test_view(): void
    {
        $this->assertTrue($this->policy->view($this->admin, $this->published));
        $this->assertTrue($this->policy->view($this->admin, $this->unpublished));
        $this->assertTrue($this->policy->view($this->student, $this->published));
        $this->assertFalse($this->policy->view($this->student, $this->unpublished));
        $this->assertFalse($this->policy->view($this->pending, $this->published));
    }

    public function test_create_update_delete_are_admin_only(): void
    {
        $this->assertTrue($this->policy->create($this->admin));
        $this->assertTrue($this->policy->update($this->admin, $this->published));
        $this->assertTrue($this->policy->delete($this->admin, $this->published));

        foreach ([$this->student, $this->pending] as $user) {
            $this->assertFalse($this->policy->create($user));
            $this->assertFalse($this->policy->update($user, $this->published));
            $this->assertFalse($this->policy->delete($user, $this->published));
        }
    }
}
