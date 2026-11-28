<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed demo accounts and courses. Credentials are for local testing only.
     */
    public function run(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        User::factory()->pending()->create([
            'name' => 'Pending Student',
            'email' => 'pending@example.com',
            'password' => 'password',
        ]);

        User::factory()->create([
            'name' => 'Approved Student',
            'email' => 'student@example.com',
            'password' => 'password',
        ]);

        Course::factory()->for($admin)->count(3)->create(['is_published' => true]);
        Course::factory()->for($admin)->count(2)->create(['is_published' => false]);
    }
}
