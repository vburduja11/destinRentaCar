<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Creates (or updates) the first Owner from ADMIN_EMAIL / ADMIN_PASSWORD. */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env before seeding the admin user.');
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => config('admin.name'), 'password' => $password, 'email_verified_at' => now()],
        );

        $user->assignRole(StaffRole::Owner->value);
    }
}
