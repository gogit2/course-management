<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PendingStudentTest extends TestCase
{
    use RefreshDatabase;

    private const PENDING_MESSAGE = 'Your account is pending admin approval.';

    private function assertPendingRejection(TestResponse $response): void
    {
        $response->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => self::PENDING_MESSAGE,
                'data' => null,
                'errors' => null,
            ]);
    }

    public function test_pending_student_can_log_in(): void
    {
        $student = User::factory()->pending()->create();

        $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.status', 'pending')
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_pending_student_cannot_list_courses(): void
    {
        Course::factory()->create(['is_published' => true]);
        Sanctum::actingAs(User::factory()->pending()->create());

        $this->assertPendingRejection($this->getJson('/api/courses'));
    }

    public function test_pending_student_cannot_view_a_course(): void
    {
        $course = Course::factory()->create(['is_published' => true]);
        Sanctum::actingAs(User::factory()->pending()->create());

        $this->assertPendingRejection($this->getJson("/api/courses/{$course->id}"));
        $this->assertPendingRejection($this->getJson('/api/courses/999'));
    }

    public function test_pending_student_cannot_create_course(): void
    {
        Sanctum::actingAs(User::factory()->pending()->create());

        $this->assertPendingRejection($this->postJson('/api/courses', [
            'title' => 'Course',
            'price' => 10,
        ]));

        $this->assertDatabaseCount('courses', 0);
    }

    public function test_pending_student_cannot_update_or_delete_course(): void
    {
        $course = Course::factory()->create(['title' => 'Original', 'is_published' => true]);
        Sanctum::actingAs(User::factory()->pending()->create());

        $this->assertPendingRejection($this->putJson("/api/courses/{$course->id}", ['title' => 'Changed']));
        $this->assertPendingRejection($this->deleteJson("/api/courses/{$course->id}"));

        $this->assertSame('Original', $course->fresh()->title);
        $this->assertModelExists($course);
    }

    public function test_pending_student_can_log_out(): void
    {
        $token = User::factory()->pending()->create()->createToken('api-token')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_approved_student_can_list_courses(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/courses')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
