<?php

use App\Domain\Agreements\AgreementTerms;
use App\Filament\Clusters\Settings\Pages\AgreementTermsPage;
use App\Models\AgreementTemplate;
use Livewire\Livewire;

/* Rental terms: the Florida draft, versioned, "Needs client approval" until the owner approves (spec §5.14, I7). */

beforeEach(fn () => seedSettings());

it('starts with version 1 of the Florida draft, waiting for the owner', function () {
    $v1 = AgreementTemplate::sole();

    expect($v1->version)->toBe(1)
        ->and($v1->approved_at)->toBeNull()
        ->and($v1->body)->toContain('## 1. Who may drive')->toContain('## 13. Notice to law enforcement')
        ->and($v1->body)->toContain('is primary for the limits of liability and personal injury protection coverage required by ss. 324.021(7) and 627.736, Florida Statutes.');
});

it('fills the rule values into the terms and never shows a made-up number', function () {
    setPolicy('drivers.min_age', 25);
    setPolicy('trip.max_days', 14);
    $html = app(AgreementTerms::class)->html(AgreementTemplate::sole());

    expect($html)->toContain('be at least 25 years old')->toContain('longer than 14 days')
        ->toContain('contact Destin Rent A Car at')->not->toContain('{min_age}')->not->toContain('{max_days}');

    setPolicy('drivers.min_age', null);
    expect(app(AgreementTerms::class)->html(AgreementTemplate::sole()))->toContain('be at least the minimum age in our rental rules');
});

it('lets a manager save new wording as a new version that the owner then approves', function () {
    $this->actingAs(manager());
    Livewire::test(AgreementTermsPage::class)
        ->set('body', AgreementTemplate::sole()->body."\n\n## 14. Extra\n\nNew wording.")
        ->call('saveVersion')
        ->assertHasNoErrors();

    $v2 = AgreementTemplate::latestVersion();
    expect($v2->version)->toBe(2)->and($v2->approved_at)->toBeNull();

    Livewire::test(AgreementTermsPage::class)->call('approve', $v2->id)->assertForbidden();

    $owner = owner();
    $this->actingAs($owner);
    Livewire::test(AgreementTermsPage::class)->call('approve', $v2->id)->assertHasNoErrors();
    expect($v2->fresh()->approved_by)->toBe($owner->id);
});

it('keeps the Florida insurance notice in every version', function () {
    $this->actingAs(manager());
    Livewire::test(AgreementTermsPage::class)
        ->set('body', "## 1. Short\n\nNo notice here.")
        ->call('saveVersion')
        ->assertHasErrors('body');

    expect(AgreementTemplate::count())->toBe(1);
});

it('hides the terms page from counter staff', function () {
    $this->actingAs(counterStaff())->get(AgreementTermsPage::getUrl())->assertForbidden();
});
