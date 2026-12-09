<?php

use App\Domain\Settings\Policy;
use App\Filament\Clusters\Settings\Pages\BusinessDetails;
use Livewire\Livewire;

beforeEach(fn () => seedSettings());

it('is closed to counter staff', function () {
    $this->actingAs(counterStaff())->get(BusinessDetails::getUrl())->assertForbidden();
});

it('shows the business details and an open legal name', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessDetails::class)
        ->assertSchemaStateSet([
            'business__name' => 'Destin Rent A Car',
            'business__phone' => '(850) 629-9209',
            'numbering__booking_prefix' => 'DRC-',
        ])
        ->assertDontSee('Not configured');
});

it('saves changes for the owner and the manager', function (string $who) {
    $this->actingAs($who());

    Livewire::test(BusinessDetails::class)
        ->fillForm(['business__legal_name' => 'Example Holdings LLC'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->get('business.legal_name'))->toBe('Example Holdings LLC');
})->with(['owner', 'manager']);

it('requires an email that looks like an email', function () {
    $this->actingAs(owner());

    Livewire::test(BusinessDetails::class)
        ->fillForm(['business__email' => 'not-an-email'])
        ->call('save')
        ->assertHasFormErrors(['business__email']);
});
