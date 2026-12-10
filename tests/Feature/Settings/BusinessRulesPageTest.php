<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Filament\Clusters\Settings\Pages\BusinessRules;
use Livewire\Livewire;

beforeEach(fn () => seedSettings());

it('is closed to counter staff', function () {
    $this->actingAs(counterStaff())->get(BusinessRules::getUrl())->assertForbidden();
});

it('opens for the owner and the manager', function (string $who) {
    $this->actingAs($who())->get(BusinessRules::getUrl())->assertOk();
})->with(['owner', 'manager']);

it('shows rule 1 as a plain question with its status, as in Figma', function () {
    $this->actingAs(manager());

    Livewire::test(BusinessRules::class)
        ->assertSee('Business rules')
        ->assertSee('Rule 1 of 27 · Drivers')
        ->assertSee('How old must the main driver be?')
        ->assertDontSee('Needs client approval')
        ->assertDontSee('of 27 approved')
        ->assertSee('Minimum driver age')
        ->assertSee('Taxes and surcharges');
});

it('lets a manager save a draft but not approve', function () {
    $manager = manager(['name' => 'Casey Lin']);
    $this->actingAs($manager);

    Livewire::test(BusinessRules::class)
        ->assertDontSee('Approve (Owner)')
        ->call('choose', 0, 25)
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->assertSee('Draft saved by Casey Lin (Manager)')
        ->assertSee('Waiting for the Owner');

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(25);
});

it('lets the owner approve a rule', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->assertSee('Approve (Owner)')
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSee('Approved');

    expect(app(Policy::class)->ruleStatus(1))->toBe(SettingStatus::Approved);
});

it('moves to the next rule after approving', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->call('approve')
        ->assertSet('current', 2)
        ->assertSee('Rule 2 of 27');
});

it('opens any rule from the list', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->call('select', 27)
        ->assertSee('Rule 27 of 27 · Money')
        ->assertDontSee('Not configured');
});

it('takes a custom number through "Other"', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->set('values.0', 24)
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(24);
});

it('shows a validation message instead of saving a bad value', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->set('values.0', 10)
        ->call('saveDraft')
        ->assertHasErrors();

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(21);
});

it('takes money in dollars and stores cents', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->call('select', 4)
        ->set('values.0', '250.00')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(app(Policy::class)->get('money.deposit_default_cents'))->toBe(25000);
});

it('refuses to approve a rule that is not filled in', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessRules::class)
        ->call('select', 12)
        ->call('approve')
        ->assertHasErrors();

    expect(app(Policy::class)->ruleStatus(12))->toBe(SettingStatus::NotConfigured);
});
