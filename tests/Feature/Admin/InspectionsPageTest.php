<?php

use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Filament\Pages\InspectionsList;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('inspections');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-11 14:00');
});

it('lists pickups and returns to inspect today first, and starts one', function () {
    readyForPickup(reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', '2027-06-11 15:00')->reservation);
    reservationWithAgreement('DRC-10470', 'Morgan Patel', '2027-06-20 15:00');
    $this->actingAs(counterStaff());

    $this->get(InspectionsList::getUrl())->assertOk()
        ->assertSee('To do today')->assertSee('#DRC-10458')->assertSee('Jordan A. Reyes')->assertSee('Pickup')
        ->assertDontSee('#DRC-10470');

    Livewire::test(InspectionsList::class)->call('start', Reservation::firstWhere('number', 'DRC-10458')->id, 'pickup')
        ->assertRedirectContains('/admin/inspections/');
    expect(Inspection::sole()->kind)->toBe(InspectionKind::Pickup);
});

it('serves inspection photos only to signed-in staff through a signed link', function () {
    $reservation = readyForPickup(reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', '2027-06-11 15:00')->reservation);
    $staff = counterStaff();
    $inspection = app(Inspections::class)->start($reservation, InspectionKind::Pickup, $staff);
    $photo = app(Inspections::class)->storePhoto($inspection, 'dashboard', UploadedFile::fake()->createWithContent('d.jpg', photoBytes()));

    $url = $photo->url();
    $this->get($url)->assertRedirect();
    $this->actingAs($staff)->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
});

it('keeps inspections away from people without staff access', function () {
    $this->actingAs(User::factory()->create());
    $this->get(InspectionsList::getUrl())->assertForbidden();
});
