<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Default accounts are for local development and automated tests only.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Skipping DatabaseSeeder: default accounts are only created in local or testing environments.');

            return;
        }

        // User::factory(10)->create();

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['full_name' => 'Test User'])->only(['full_name', 'password_hash', 'role'])
        );

        $this->call(PackageSeeder::class);
    }
}
