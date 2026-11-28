<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_can_list_students(): void
    {
        $pending = User::factory()->pending()->create(['created_at' => now()]);
        $approved = User::factory()->create(['created_at' => now()->subDay()]);
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/students')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Students retrieved successfully')
            ->assertJsonPath('errors', null)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.data.0.id', $pending->id)
            ->assertJsonPath('data.data.0.status', 'pending')
            ->assertJsonPath('data.data.1.id', $approved->id)
            ->assertJsonPath('data.data.1.status', 'approved');

        $this->assertSame(
            ['id', 'name', 'email', 'status', 'created_at'],
            array_keys($response->json('data.data.0'))
        );
        $this->assertNotContains($this->admin->id, array_column($response->json('data.data'), 'id'));
    }

    public function test_student_list_is_paginated(): void
    {
        User::factory()->count(12)->create();
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/students')
            ->assertOk()
            ->assertJsonCount(10, 'data.data')
            ->assertJsonPath('data.total', 12);
    }

    public function test_admin_can_filter_students_by_status(): void
    {
        $pending = User::factory()->pending()->create();
        $approved = User::factory()->create();
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/students?status=pending')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $pending->id);

        $this->getJson('/api/students?status=approved')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $approved->id);
    }

    public function test_invalid_status_filter_returns_validation_error(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/students?status=banned')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation Error')
            ->assertJsonValidationErrors('status');
    }

    public function test_admin_can_approve_pending_student(): void
    {
        $student = User::factory()->pending()->create();
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/students/{$student->id}/approve")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Student approved successfully.')
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('errors', null);

        $this->assertDatabaseHas('users', ['id' => $student->id, 'status' => 'approved']);
    }

    public function test_approving_an_approved_student_is_idempotent(): void
    {
        $student = User::factory()->create();
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/students/{$student->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('users', ['id' => $student->id, 'status' => 'approved']);
    }

    public function test_approving_missing_student_returns_404(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson('/api/students/999/approve')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Student not found with ID 999');
    }

    public function test_approving_an_admin_returns_404(): void
    {
        $otherAdmin = User::factory()->admin()->create();
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/students/{$otherAdmin->id}/approve")
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_students_cannot_list_or_approve_students(): void
    {
        $target = User::factory()->pending()->create();

        foreach ([User::factory()->create(), User::factory()->pending()->create()] as $student) {
            Sanctum::actingAs($student);

            $this->getJson('/api/students')
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'This action is unauthorized.')
                ->assertJsonPath('data', null);

            $this->getJson('/api/students?status=banned')->assertForbidden();

            $this->patchJson("/api/students/{$target->id}/approve")
                ->assertForbidden()
                ->assertJsonPath('success', false);
        }

        $this->assertDatabaseHas('users', ['id' => $target->id, 'status' => 'pending']);
    }

    public function test_guest_cannot_list_or_approve_students(): void
    {
        $target = User::factory()->pending()->create();

        $this->getJson('/api/students')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated');

        $this->patchJson("/api/students/{$target->id}/approve")
            ->assertUnauthorized();
    }

    public function test_approved_student_can_access_courses_after_approval(): void
    {
        $student = User::factory()->pending()->create();
        $token = $student->createToken('api-token')->plainTextToken;

        $this->withToken($token)->getJson('/api/courses')->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/students/{$student->id}/approve")->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/courses')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
