<?php

use App\Filament\Clusters\Settings\Resources\Staff\Pages\ListStaff;
use App\Filament\Clusters\Settings\Resources\Staff\StaffResource;
use Database\Seeders\RoleSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/* Notion I8: staff login with an authenticator app and recovery codes; required at launch, optional before, so test logins stay simple. */

it('lets staff in with just a password while the site is not live', function () {
    config(['drc.mfa_required' => false]);
    $this->actingAs(manager());

    $this->get('/admin')->assertOk();
    expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeFalse();
});

it('sends staff without an authenticator to set one up once it is required', function () {
    // Decided when the app starts (routes), the way production starts with DRC_MFA_REQUIRED on.
    putenv('DRC_MFA_REQUIRED=true');
    $_ENV['DRC_MFA_REQUIRED'] = $_SERVER['DRC_MFA_REQUIRED'] = 'true';
    // Dotenv may overwrite values it loaded itself earlier (CI's .env has false): start a fresh env repository.
    $resetEnv = fn () => (new ReflectionProperty(Env::class, 'repository'))->setValue(null, null);
    $resetEnv();
    try {
        $this->refreshApplication();
        // The new app has a new database connection: wrap it in a transaction too, or this test's rows stay behind.
        $this->beginDatabaseTransaction();
        $this->seed(RoleSeeder::class);
        $this->actingAs(manager());

        expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeTrue();
        $this->get('/admin')->assertRedirectContains('multi-factor-authentication');
    } finally {
        putenv('DRC_MFA_REQUIRED');
        unset($_ENV['DRC_MFA_REQUIRED'], $_SERVER['DRC_MFA_REQUIRED']);
        $resetEnv();
    }
});

it('keeps the authenticator secret and recovery codes encrypted', function () {
    $user = manager();
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->saveAppAuthenticationSecret($secret);
    $user->saveAppAuthenticationRecoveryCodes(['aaaa-bbbb']);

    $row = DB::table('users')->where('id', $user->id)->first();
    expect($row->app_authentication_secret)->not->toContain($secret)
        ->and($row->app_authentication_recovery_codes)->not->toContain('aaaa-bbbb')
        ->and($user->fresh()->getAppAuthenticationSecret())->toBe($secret);
});

it('asks for the code at login once a staff member has an authenticator', function () {
    config(['drc.mfa_required' => false]);
    $user = manager(['email' => 'casey@example.com', 'password' => 'secret-password-1']);
    $user->saveAppAuthenticationSecret(app(Google2FA::class)->generateSecretKey());

    Livewire::test(Login::class)
        ->fillForm(['email' => 'casey@example.com', 'password' => 'secret-password-1'])
        ->call('authenticate')
        ->assertSee('Confirm sign in');
    $this->assertGuest();
});

it('lets the owner reset a staff member\'s authenticator, and nobody else', function () {
    $staff = counterStaff();
    $staff->saveAppAuthenticationSecret(app(Google2FA::class)->generateSecretKey());

    $this->actingAs(manager());
    $this->get(StaffResource::getUrl())->assertForbidden();

    $this->actingAs(owner());
    Livewire::test(ListStaff::class)->callTableAction('resetMfa', $staff);
    expect($staff->fresh()->getAppAuthenticationSecret())->toBeNull();
});

it('locks out deactivated staff but keeps their name on history', function () {
    $staff = counterStaff(['name' => 'Morgan Diaz']);
    $this->actingAs(owner());
    Livewire::test(ListStaff::class)->callTableAction('deactivate', $staff);

    expect($staff->fresh()->is_active)->toBeFalse()->and($staff->fresh()->exists)->toBeTrue();
    $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
});

it('records the last login', function () {
    $user = manager(['email' => 'casey@example.com', 'password' => 'secret-password-1']);
    Livewire::test(Login::class)
        ->fillForm(['email' => 'casey@example.com', 'password' => 'secret-password-1'])->call('authenticate');

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('lets staff turn on two-step login from their account page before it is required', function () {
    $this->actingAs(counterStaff());

    $this->get(filament()->getProfileUrl())->assertOk()->assertSee('Authenticator app')->assertSee('Set up');
    $this->get('/admin')->assertSee('Account &amp; two-step login', false);
});
