<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

it('creates the three staff roles', function () {
    $this->seed(RoleSeeder::class);

    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe(['Counter staff', 'Manager', 'Owner']);
});

it('is safe to run the role seeder twice', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(RoleSeeder::class);

    expect(Role::count())->toBe(3);
});

it('lets every staff role into the admin panel', function (string $role) {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)->get('/admin')->assertOk();
})->with(['Owner', 'Manager', 'Counter staff']);
