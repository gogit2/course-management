<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublishedCoursesTest extends TestCase
{
    use RefreshDatabase;

    private Course $published;

    private Course $unpublished;

    protected function setUp(): void
    {
        parent::setUp();

        $this->published = Course::factory()->create(['title' => 'Course A', 'is_published' => true]);
        $this->unpublished = Course::factory()->create(['title' => 'Course B', 'is_published' => false]);
    }

    public function test_approved_student_sees_only_published_courses(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/courses')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1);

        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($this->published->id, $ids);
        $this->assertNotContains($this->unpublished->id, $ids);
    }

    public function test_approved_student_can_view_published_course(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/courses/{$this->published->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $this->published->id);
    }

    public function test_approved_student_gets_404_for_unpublished_course(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/courses/{$this->unpublished->id}")
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', "Course not found with ID {$this->unpublished->id}")
            ->assertJsonPath('data', null);
    }

    public function test_admin_sees_published_and_unpublished_courses(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->getJson('/api/courses')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $ids = array_column($response->json('data.data'), 'id');
        $this->assertContains($this->published->id, $ids);
        $this->assertContains($this->unpublished->id, $ids);
    }

    public function test_admin_can_view_unpublished_course(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/courses/{$this->unpublished->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->unpublished->id)
            ->assertJsonPath('data.is_published', false);
    }
}
