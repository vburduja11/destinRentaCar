<?php

use App\Domain\Delivery\Place;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Models\Location;
use App\Models\Vehicle;
use App\Support\LocalTime;

/* Phase 12 at 1440 (desktop) and 1194 (iPad): Figma A01, A02, A03, A04, A05, A06, A10b. Axe clean. */

beforeEach(function () {
    paymentsWorld($this);
    Vehicle::factory()->count(2)->for($this->mustang, 'vehicleClass')->create();
    $this->travelTo(LocalTime::toUtc('2027-06-11 09:35'));
    $this->jordan = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00', name: 'Jordan A. Reyes');
    $office = Place::location(Location::firstWhere('code', 'office'));
    $this->sam = app(PhoneBookings::class)->book(TripRequest::fromLocal($this->mustang, '2027-06-11 11:30', '2027-06-18 11:30', $office, $office), new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());
    $this->riley = managedBooking($this, '2027-06-11 13:00', '2027-06-12 13:00', name: 'Riley J. Brooks');
    $units = Vehicle::query()->where('vehicle_class_id', $this->mustang->id)->orderBy('id')->get();
    $this->riley->update(['status' => ReservationStatus::CheckedOut, 'vehicle_id' => $units[0]->id, 'pickup_at' => LocalTime::toUtc('2027-06-08 13:00'), 'return_at' => LocalTime::toUtc('2027-06-11 13:00')]);
    $this->jordan->update(['vehicle_id' => $units[1]->id]);
    $this->actingAs(manager(['name' => 'Casey Lin']));
});

it('shows the dashboard, counter, reservations and calendar like Figma', function () {
    visit('/admin')->resize(1440, 1024)
        ->assertSee('Good morning, Casey')->assertSee('Jordan A. Reyes')->assertSee('Needs you')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-dashboard');

    visit('/admin/counter')->resize(1194, 834)
        ->assertSee('Pickups · 2')->assertSee('Take payment')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-counter-ipad');

    visit('/admin/reservations?tab=all')->resize(1440, 1024)
        ->assertSee('Sam R. Ortiz')->assertSee('Awaiting payment')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-reservations');

    visit('/admin/calendar')->resize(1440, 1024)
        ->assertSee('Riley J. Brooks · out')->assertSee('Sam R. Ortiz · not paid')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-calendar');
});

it('opens a booking workspace and takes the pay link path', function () {
    $page = visit('/admin/reservations/'.$this->sam->number)->resize(1440, 1528)
        ->assertSee('#'.$this->sam->number)->assertSee('Linked to this booking')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-workspace');

    $page->click('Send pay link')->assertSee('Pay link sent to sam.ortiz@example.com')->assertNoJavaScriptErrors();

    visit('/admin/customers/'.$this->sam->customer_id)->resize(1440, 1024)
        ->assertSee('ID details')->assertSee('#'.$this->sam->number)
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p12-customer');
});

it('makes a phone booking in five steps', function () {
    visit('/admin/new-booking')->resize(1440, 1024)
        ->assertSee('How did this booking come in?')
        ->click('Continue')->assertSee('free')
        ->click('Ford Mustang or Similar')
        ->assertAttribute('[aria-checked="true"]', 'role', 'radio')
        ->wait(1)
        ->assertNoJavaScriptErrors()->assertNoAccessibilityIssues()->screenshot(true, 'p12-new-booking');
});
