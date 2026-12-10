<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Filament\Clusters\Settings\Pages\NeedsApproval;
use App\Models\Setting;
use Livewire\Livewire;

/* Settings › Needs approval: the owner's answers in one list, a quick edit and an Approve toggle (docs/OWNER-QUESTIONS.md). */

beforeEach(fn () => seedSettings());

function markSetting(string $key, mixed $value, SettingStatus $status): void
{
    Setting::where('key', $key)->update(['value' => json_encode($value), 'status' => $status]);
    app(Policy::class)->flush();
}

it('is closed to counter staff and open to the owner and the manager', function () {
    $this->actingAs(counterStaff())->get(NeedsApproval::getUrl())->assertForbidden();
    $this->actingAs(owner())->get(NeedsApproval::getUrl())->assertOk();
    $this->actingAs(manager())->get(NeedsApproval::getUrl())->assertOk();
});

it('shows only the values that need client approval while the filter is on', function () {
    markSetting('money.late_return_fee_cents', 2500, SettingStatus::NeedsClientApproval);
    markSetting('drivers.min_age', 21, SettingStatus::Approved);
    $this->actingAs(owner());

    Livewire::test(NeedsApproval::class)
        ->assertSet('onlyPending', true)
        ->assertSee('Late fee')
        ->assertSee('Rule 11')
        ->assertDontSee('Minimum age')
        ->set('onlyPending', false)
        ->assertSee('Minimum age');
});

it('lists business details waiting for the owner, like the WhatsApp number', function () {
    markSetting('business.whatsapp', '(555) 555-0142', SettingStatus::NeedsClientApproval);
    $this->actingAs(owner());

    Livewire::test(NeedsApproval::class)->assertSee('WhatsApp number')->assertSee('Business details');
});

it('quick-edits a value in display units and keeps it waiting for the owner', function () {
    markSetting('money.late_return_fee_cents', 2500, SettingStatus::NeedsClientApproval);
    $this->actingAs(manager());

    Livewire::test(NeedsApproval::class)
        ->assertSet('drafts.money__late_return_fee_cents', '25.00')
        ->set('drafts.money__late_return_fee_cents', '30')
        ->call('save', 'money.late_return_fee_cents')
        ->assertHasNoErrors();

    expect(app(Policy::class)->get('money.late_return_fee_cents'))->toBe(3000)
        ->and(app(Policy::class)->status('money.late_return_fee_cents'))->toBe(SettingStatus::NeedsClientApproval);
});

it('refuses a value that is not valid for the setting', function () {
    markSetting('drivers.min_age', 21, SettingStatus::NeedsClientApproval);
    $this->actingAs(owner());

    Livewire::test(NeedsApproval::class)
        ->set('drafts.drivers__min_age', 'abc')
        ->call('save', 'drivers.min_age')
        ->assertHasErrors();

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(21);
});

it('lets the owner approve a value, which drops it from the filtered list, and undo it', function () {
    markSetting('money.late_return_fee_cents', 2500, SettingStatus::NeedsClientApproval);
    $owner = owner();
    $this->actingAs($owner);

    Livewire::test(NeedsApproval::class)
        ->call('toggleApproval', 'money.late_return_fee_cents')
        ->assertHasNoErrors()
        ->assertDontSee('Late fee');

    $row = Setting::firstWhere('key', 'money.late_return_fee_cents');
    expect($row->status)->toBe(SettingStatus::Approved)->and($row->approved_by)->toBe($owner->id);

    Livewire::test(NeedsApproval::class)
        ->set('onlyPending', false)
        ->call('toggleApproval', 'money.late_return_fee_cents');

    expect(Setting::firstWhere('key', 'money.late_return_fee_cents')->status)->toBe(SettingStatus::NeedsClientApproval);
});

it('does not let a manager approve', function () {
    markSetting('money.late_return_fee_cents', 2500, SettingStatus::NeedsClientApproval);
    $this->actingAs(manager());

    Livewire::test(NeedsApproval::class)
        ->assertDontSeeHtml('wire:click="toggleApproval(')
        ->call('toggleApproval', 'money.late_return_fee_cents')
        ->assertForbidden();
});

it('will not approve an empty value', function () {
    markSetting('money.late_return_fee_cents', null, SettingStatus::NotConfigured);
    $this->actingAs(owner());

    Livewire::test(NeedsApproval::class)
        ->assertSee('Late fee')
        ->call('toggleApproval', 'money.late_return_fee_cents')
        ->assertHasErrors('money.late_return_fee_cents');

    expect(Setting::firstWhere('key', 'money.late_return_fee_cents')->status)->toBe(SettingStatus::NotConfigured);
});
