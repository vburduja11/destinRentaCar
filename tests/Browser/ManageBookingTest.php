<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ManageAccess;
use App\Models\Driver;
use Illuminate\Support\Facades\Mail;

/* Manage My Booking against Figma 334:897, 334:1057, 336:404, 336:690, 336:876 (1440) and M02 (390). Axe clean. */

beforeEach(function () {
    paymentsWorld($this);
    setPolicy('business.phone', '(555) 010-0199');
    setPolicy('business.email', 'hello@example.com');
    Mail::fake();
    // Sam is an additional driver, so a change can only be priced once rule 20 has a fee (never invented).
    setPolicy('drivers.additional_driver_fee_cents', 1500);
    setPolicy('drivers.additional_driver_fee_per', 'day');
    $this->reservation = managedBooking($this, addons: [$this->cooler->id => 1]);
    $jordan = Driver::create(['name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Approved]);
    $sam = Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000-000-00-000-0', 'license_state' => 'Florida, USA', 'license_expires' => '2030-02-02', 'status' => DriverStatus::NeedsPhoto]);
    $this->reservation->drivers()->attach([$jordan->id => ['role' => 'main'], $sam->id => ['role' => 'additional']]);
    $link = parse_url(app(ManageAccess::class)->link($this->reservation, 30));
    $this->open = $link['path'].'?'.$link['query'];
});

it('finds a booking like Figma 01', function () {
    visit('/my-booking')->resize(1440, 900)
        ->assertSee('Find your booking')
        ->type('#f-number', $this->reservation->number)
        ->type('#f-email', 'jordan.a.reyes@example.com')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p11-find')
        ->click('Email me a secure link')
        ->assertSee('Check your email')
        ->wait(1)
        ->screenshot(true, 'p11-link-sent');
});

it('shows the booking dashboard like Figma 02, desktop and mobile', function () {
    visit($this->open)->resize(1440, 1100)
        ->assertSee('Your Mustang trip, Jun 11 to Jun 14')
        ->assertSee('Paid in full')
        ->assertSee('Needs a new photo')
        ->assertSee('Manage your booking')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p11-dashboard')
        ->resize(390, 844)
        ->wait(1)
        ->screenshot(true, 'p11-dashboard-mobile');
});

it('extends the trip and pays on the saved card like Figma 03', function () {
    $page = visit($this->open)->resize(1440, 900);
    $page->click('Extend')
        ->assertSee('Extend your rental')
        ->click('[wire\\:click="quickExtend(1)"]')
        ->assertSee('The car is free for your new dates')
        ->assertSee('Now · 4 days')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p11-extend')
        ->click('[wire\\:click="save"]')
        ->assertSee('was charged and your booking is updated')
        ->assertSee('Jun 15');

    expect($this->reservation->fresh()->days)->toBe(4);
});

it('adds a driver or extras like Figma 05', function () {
    visit($this->open)->resize(1440, 1000)->click('Add a driver')
        ->assertSee('Add a driver or extras')
        ->type('#f-driver-name', 'Casey Lin')
        ->click('[aria-label="One more Cooler"]')
        ->assertSee('To pay now')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p11-add');
});

it('shows the refund before cancelling like Figma 06', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);

    visit($this->open)->resize(1440, 900)
        ->click('Cancel booking')
        ->assertSee('Cancel your booking')
        ->assertSee('back to Visa ending 4242')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p11-cancel');
});
