<?php

use App\Domain\Agreements\AgreementStatus;
use App\Filament\Pages\Agreements;
use App\Filament\Pages\SignAtCounter;
use App\Models\Agreement;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* Figma A08b "Agreements — list & detail" (391:3230) and A08 "iPad · Agreement — sign at counter" (391:3011). */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-10 14:00');
});

it('lists agreements with their status and shows the selected one', function () {
    $a = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes');
    reservationWithAgreement('DRC-10459', 'Riley J. Brooks');
    $this->actingAs(counterStaff());

    $this->get(Agreements::getUrl())->assertOk()
        ->assertSee('Read-only once signed. A change means void and reissue a new version.')
        ->assertSee('RA-10458 · v1')->assertSee('RA-10459 · v1')->assertSee('Waiting to sign');

    Livewire::test(Agreements::class)->call('select', $a->id)
        ->assertSee('RA-10458 · version 1')->assertSee('#DRC-10458')->assertSee('Jordan A. Reyes')
        ->assertSee('Version 1 · Needs client approval');
});

it('voids and reissues as a new version, for managers and owners only, with a reason', function () {
    $a = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes');

    $this->actingAs(counterStaff());
    Livewire::test(Agreements::class)->call('select', $a->id)->set('voidReason', 'Wrong dates')->call('voidAndReissue')->assertForbidden();

    $this->actingAs(manager());
    Livewire::test(Agreements::class)->call('select', $a->id)->call('voidAndReissue')->assertHasErrors('voidReason');
    Livewire::test(Agreements::class)->call('select', $a->id)->set('voidReason', 'Dates changed')->call('voidAndReissue')->assertHasNoErrors();

    expect($a->fresh()->status)->toBe(AgreementStatus::Voided)
        ->and($a->fresh()->void_reason)->toBe('Dates changed');
    $v2 = Agreement::where('number', 'RA-10458')->where('version', 2)->sole();
    expect($v2->status)->toBe(AgreementStatus::Waiting);
});

it('signs at the counter with the renter and the clerk on the iPad', function () {
    $a = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes');
    $clerk = counterStaff();
    $this->actingAs($clerk);

    $this->get(SignAtCounter::getUrl(['agreement' => $a->id]))->assertOk()
        ->assertSee('Rental agreement RA-10458')->assertSee('Key terms · renter initials each one')
        ->assertSee('Renter · Jordan A. Reyes')->assertSee('Clerk · Casey Lin');

    Livewire::test(SignAtCounter::class, ['agreement' => $a->id])->call('finish')
        ->assertHasErrors(['initials.fuel', 'renterSignature', 'clerkSignature']);

    Livewire::test(SignAtCounter::class, ['agreement' => $a->id])
        ->set('initials', ['fuel' => 'JAR', 'damage' => 'JAR', 'prohibited' => 'JAR', 'insurance' => 'JAR'])
        ->set('renterSignature', [[[10, 40], [30, 10], [50, 60], [70, 15], [90, 50]]])
        ->set('clerkSignature', [[[5, 5], [25, 30], [45, 8], [65, 35], [85, 12]]])
        ->set('checkedCar', true)
        ->call('finish')
        ->assertHasNoErrors()
        ->assertRedirect(Agreements::getUrl(['agreement' => $a->id]));

    $a->refresh();
    expect($a->status)->toBe(AgreementStatus::Signed)->and($a->signed_via)->toBe('counter')
        ->and($a->clerk_id)->toBe($clerk->id)->and($a->clerk_signed_at)->not->toBeNull();
});

it('does not reopen a signed agreement for signing', function () {
    $a = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes');
    $a->update(['status' => AgreementStatus::Signed, 'renter_signed_at' => now()]);
    $this->actingAs(counterStaff());

    $this->get(SignAtCounter::getUrl(['agreement' => $a->id]))->assertRedirect(Agreements::getUrl(['agreement' => $a->id]));
});
