<?php

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('redirects guests from /admin to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('seeds the first admin from env vars, never a hard-coded password', function () {
    config()->set('admin.email', 'owner@example.com');
    config()->set('admin.password', 'from-env-123');

    $this->seed([RoleSeeder::class, AdminUserSeeder::class]);

    $admin = User::where('email', 'owner@example.com')->sole();
    expect(Hash::check('from-env-123', $admin->password))->toBeTrue();
    expect($admin->hasRole('Owner'))->toBeTrue();
});

it('refuses to seed an admin when the env vars are missing', function () {
    config()->set('admin.email', null);
    config()->set('admin.password', null);

    $this->seed([RoleSeeder::class, AdminUserSeeder::class]);
})->throws(RuntimeException::class);

it('lets the seeded admin log in to /admin', function () {
    config()->set('admin.email', 'owner@example.com');
    config()->set('admin.password', 'from-env-123');
    $this->seed([RoleSeeder::class, AdminUserSeeder::class]);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'owner@example.com', 'password' => 'from-env-123'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/admin');

    $this->assertAuthenticated();
    $this->get('/admin')->assertOk();
});

it('rejects a wrong password', function () {
    config()->set('admin.email', 'owner@example.com');
    config()->set('admin.password', 'from-env-123');
    $this->seed([RoleSeeder::class, AdminUserSeeder::class]);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'owner@example.com', 'password' => 'wrong'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
});

it('blocks users without a staff role from the panel', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('uses self-hosted Geist in the admin, with no outside font service', function () {
    $html = $this->get('/admin/login')->assertOk()->getContent();

    expect($html)->not->toContain('fonts.bunny.net')
        ->not->toContain('fonts.googleapis.com')
        ->toContain('Geist');
});
