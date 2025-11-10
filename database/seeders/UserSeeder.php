<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Create test user with known secret token
        User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
            'secret_token' => 'test-secret-token-12345', // Known token for testing
        ]);

        // Create additional users with random secret tokens
        User::factory(9)->create()->each(function ($user) {
            $user->update([
                'secret_token' => Str::random(64), // Generate unique 64-char token
            ]);
        });
    }
}
