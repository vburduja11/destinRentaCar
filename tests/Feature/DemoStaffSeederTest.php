<?php

use App\Models\User;
use Database\Seeders\DemoStaffSeeder;
use Database\Seeders\RoleSeeder;

it('adds a fictional manager and counter staff on local, using the admin password', function () {
    app()->detectEnvironment(fn () => 'local');
    config()->set('admin.password', 'from-env-123');
    $this->seed([RoleSeeder::class, DemoStaffSeeder::class]);

    expect(User::firstWhere('email', 'manager@example.com')->hasRole('Manager'))->toBeTrue()
        ->and(User::firstWhere('email', 'counter@example.com')->hasRole('Counter staff'))->toBeTrue()
        ->and(Hash::check('from-env-123', User::firstWhere('email', 'counter@example.com')->password))->toBeTrue();
});

it('never adds demo staff outside local', function () {
    app()->detectEnvironment(fn () => 'production');
    config()->set('admin.password', 'from-env-123');
    $this->seed([RoleSeeder::class, DemoStaffSeeder::class]);

    expect(User::where('email', 'like', '%@example.com')->count())->toBe(0);
});
