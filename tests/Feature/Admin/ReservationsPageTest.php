<?php

use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\Reservations;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Livewire\Livewire;

/* Figma A03 "Reservations" (380:1801). */

beforeEach(function () {
    paymentsWorld($this);
    Vehicle::factory()->count(3)->for($this->mustang, 'vehicleClass')->create();
    $this->travelTo(LocalTime::toUtc('2027-06-01 09:00'));
    $this->today = managedBooking($this, '2027-06-01 10:00', '2027-06-04 10:00', name: 'Jordan A. Reyes');
    $this->later = managedBooking($this, '2027-06-20 10:00', '2027-06-22 10:00', name: 'Sam R. Ortiz');
    $this->out = managedBooking($this, '2027-06-01 10:00', '2027-06-03 10:00', name: 'Riley J. Brooks');
    $this->out->update(['status' => ReservationStatus::CheckedOut, 'pickup_at' => LocalTime::toUtc('2027-05-29 10:00'), 'return_at' => LocalTime::toUtc('2027-06-01 08:00')]);
    $this->phone = managedBooking($this, '2027-06-25 10:00', '2027-06-27 10:00', name: 'Morgan Patel');
    $this->phone->update(['status' => ReservationStatus::PendingPayment, 'source' => 'phone']);
});

it('lists every booking with Figma columns, today first, each row opening the booking', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Reservations::class)
        ->assertSee('Every booking, online, phone and walk-in. Click a row to open the booking.')
        ->assertSeeInOrder(['Today', 'Upcoming', 'Out now', 'Returns due', 'Needs attention', 'Cancelled', 'All'])
        ->assertSeeInOrder(['Booking', 'Customer', 'Car', 'Dates', 'Place', 'Status', 'To pay'])
        ->assertSee('#'.$this->today->number)->assertSee('Jordan A. Reyes')->assertSee('Jun 1 – Jun 4')
        ->assertDontSee('Sam R. Ortiz')
        ->assertSee(ReservationWorkspace::getUrl(['number' => $this->today->number]), false)
        ->assertSee('Central Time');
});

it('filters by tab', function () {
    $this->actingAs(counterStaff());
    $page = Livewire::test(Reservations::class);

    $page->set('tab', 'upcoming')->assertSee('Sam R. Ortiz')->assertSee('Morgan Patel')->assertDontSee('Jordan A. Reyes');
    $page->set('tab', 'out')->assertSee('Riley J. Brooks')->assertDontSee('Sam R. Ortiz');
    $page->set('tab', 'returns')->assertSee('Riley J. Brooks')->assertSee('Overdue');
    $page->set('tab', 'attention')->assertSee('Morgan Patel')->assertSee('Riley J. Brooks')->assertSee('Awaiting payment')->assertDontSee('Sam R. Ortiz');
    $page->set('tab', 'all')->assertSee('Sam R. Ortiz')->assertSee('Jordan A. Reyes');
});

it('filters by source and awaiting payment, and shows what is owed', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Reservations::class)->set('tab', 'all')
        ->set('source', 'phone')->assertSee('Morgan Patel')->assertSee('Phone')->assertDontSee('Sam R. Ortiz')
        ->set('source', '')->set('awaitingPayment', true)->assertSee('Morgan Patel')->assertDontSee('Jordan A. Reyes');
});

it('searches by number, name, email or phone', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Reservations::class)->set('tab', 'all')
        ->set('search', 'ortiz')->assertSee('Sam R. Ortiz')->assertDontSee('Jordan A. Reyes')
        ->set('search', $this->phone->number)->assertSee('Morgan Patel')->assertDontSee('Sam R. Ortiz');
});

it('exports the list as CSV', function () {
    $this->actingAs(manager());

    $csv = Livewire::test(Reservations::class)->set('tab', 'all')->call('exportCsv');
    $csv->assertFileDownloaded('reservations.csv');
});

it('is for staff only', function () {
    $this->get('/admin/reservations')->assertRedirect('/admin/login');
});
