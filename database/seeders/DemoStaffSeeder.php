<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local only: one fictional user per staff role, so each role can be tried out.
 * Same password as the admin (ADMIN_PASSWORD). Never runs outside local.
 */
class DemoStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || blank(config('admin.password'))) {
            return;
        }

        foreach ([
            ['Sam R. Ortiz', 'manager@example.com', StaffRole::Manager],
            ['Casey Lin', 'counter@example.com', StaffRole::CounterStaff],
        ] as [$name, $email, $role]) {
            User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => config('admin.password'), 'email_verified_at' => now()],
            )->syncRoles([$role->value]);
        }
    }
}
