<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Course write access is admin-only (Task 2 replaces the Task 1 owner-only rule).
 */
class CourseAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();

        // Owned by a different admin, so these tests don't depend on ownership.
        $this->course = Course::factory()->for(User::factory()->admin())->create([
            'title' => 'Original title',
            'price' => 10,
            'is_published' => true,
        ]);
    }

    public function test_admin_can_create_course(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/courses', ['title' => 'New course', 'price' => 20])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_id', $this->admin->id);
    }

    public function test_admin_can_update_any_course(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/courses/{$this->course->id}", ['title' => 'New title'])
            ->assertOk()
            ->assertJsonPath('data.title', 'New title');
    }

    public function test_admin_can_delete_any_course(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/courses/{$this->course->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertModelMissing($this->course);
    }

    public function test_student_cannot_create_course(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/courses', ['title' => 'Hacked', 'price' => 0])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You are not allowed to create courses')
            ->assertJsonPath('errors', null);

        $this->assertDatabaseMissing('courses', ['title' => 'Hacked']);
    }

    public function test_student_cannot_update_course(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/courses/{$this->course->id}", [
            'title' => 'Hacked',
            'price' => 0,
        ])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You are not allowed to update this course');

        $this->course->refresh();
        $this->assertSame('Original title', $this->course->title);
        $this->assertEquals(10, $this->course->price);
    }

    public function test_student_cannot_delete_course(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/courses/{$this->course->id}")
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You are not allowed to delete this course');

        $this->assertModelExists($this->course);
    }

    public function test_student_with_invalid_body_gets_403_not_422(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/courses', ['price' => 'abc'])->assertForbidden();
        $this->putJson("/api/courses/{$this->course->id}", ['price' => 'abc'])->assertForbidden();
    }

    public function test_guest_cannot_update_or_delete_course(): void
    {
        $this->putJson("/api/courses/{$this->course->id}", ['title' => 'Hacked'])
            ->assertUnauthorized();

        $this->deleteJson("/api/courses/{$this->course->id}")
            ->assertUnauthorized();

        $this->assertSame('Original title', $this->course->fresh()->title);
    }
}
