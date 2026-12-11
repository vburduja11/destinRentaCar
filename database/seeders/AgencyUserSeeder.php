<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * SEO phase 2: the agency login from AGENCY_EMAIL / AGENCY_PASSWORD, with the Agency role. Skipped when they
 * are not set (the owner's install). The role is never offered on the owner's Staff screen.
 */
class AgencyUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.agency_email');
        $password = config('admin.agency_password');
        if (blank($email) || blank($password)) {
            return;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => config('admin.agency_name'), 'password' => $password, 'email_verified_at' => now(), 'is_active' => true],
        );
        $user->syncRoles([StaffRole::Agency->value]);
    }
}
