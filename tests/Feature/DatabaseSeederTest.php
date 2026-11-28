<?php

namespace Tests\Feature;

use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_demo_accounts_and_courses(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => 'admin', 'status' => 'approved']);
        $this->assertDatabaseHas('users', ['email' => 'pending@example.com', 'role' => 'student', 'status' => 'pending']);
        $this->assertDatabaseHas('users', ['email' => 'student@example.com', 'role' => 'student', 'status' => 'approved']);

        $this->assertGreaterThanOrEqual(1, Course::where('is_published', true)->count());
        $this->assertGreaterThanOrEqual(1, Course::where('is_published', false)->count());

        $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'admin');
    }
}
