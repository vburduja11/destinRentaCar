<?php

use App\Enums\StaffRole;
use App\Filament\Clusters\Agency\AgencyCluster;
use App\Filament\Clusters\Settings\Resources\Staff\StaffResource;
use App\Models\User;
use Filament\Facades\Filament;

/* SEO phase 2 · Agency control: an "Agency" role above the owner, given only by seeder or CLI. */

beforeEach(fn () => seedSettings());

/** Every page and resource in the Agency area, by URL. */
function agencyUrls(): array
{
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return collect(Filament::getPanel('admin')->getPages())
        ->merge(Filament::getPanel('admin')->getResources())
        ->filter(fn (string $class) => method_exists($class, 'getCluster') && $class::getCluster() === AgencyCluster::class)
        ->map(fn (string $class) => $class::getUrl())
        ->values()->all();
}

it('has agency pages for SEO, redirects, content, search settings, the GBP checklist and the audit log', function () {
    $this->actingAs(agency());
    $paths = collect(agencyUrls())->map(fn ($u) => parse_url($u, PHP_URL_PATH))->implode(' ');

    expect($paths)->toContain('seo-health')->toContain('page-seo')->toContain('redirects')->toContain('not-found')
        ->toContain('posts')->toContain('authors')->toContain('search-settings')->toContain('google-business-profile')->toContain('audit-log');
});

it('opens every agency page for the agency role', function () {
    $this->actingAs(agency());
    foreach (agencyUrls() as $url) {
        $this->get($url)->assertOk();
    }
});

it('answers 403 on every agency page for owner, manager and counter staff', function (string $role) {
    $this->actingAs(agency());
    $urls = agencyUrls();
    expect($urls)->not->toBeEmpty();

    $this->actingAs(staff(StaffRole::from($role)));
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
})->with(['Owner', 'Manager', 'Counter staff']);

it('never shows the Agency menu or SEO health to the owner', function () {
    $this->actingAs(owner())->get('/admin')->assertOk()
        ->assertDontSee('Agency')->assertDontSee('SEO health');

    $this->actingAs(agency())->get('/admin')->assertOk()->assertSee('Agency');
});

it('grants the role only from the command line, and hides agency users from the owner', function () {
    $user = manager(['email' => 'seo@example.com']);
    $this->artisan('agency:grant', ['email' => 'seo@example.com'])->assertSuccessful();

    expect($user->fresh()->hasRole('Agency'))->toBeTrue()
        ->and(array_keys(StaffResource::roleOptions()))->not->toContain('Agency')
        ->and(StaffResource::getEloquentQuery()->pluck('email'))->not->toContain('seo@example.com');

    $this->artisan('agency:grant', ['email' => 'nobody@example.com'])->assertFailed();
});

it('lets the agency do everything the owner can', function () {
    $agency = agency();
    foreach (['settings.approve', 'staff.manage', 'refunds.create', 'agency.manage'] as $permission) {
        expect($agency->can($permission))->toBeTrue();
    }
    expect(owner()->can('agency.manage'))->toBeFalse()
        ->and(User::role('Agency')->count())->toBe(1);
});
