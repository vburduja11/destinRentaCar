<?php

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\AirportHandoffs;
use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ManageAccess;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/* Phase 13: Figma A05 Documents and Emails tabs, A15 Documents, A13 Reports, Vehicle performance, airport handoff, renter documents. Axe clean. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Storage::fake('documents');
    Vehicle::factory()->count(2)->for($this->mustang, 'vehicleClass')->create();
    $this->travelTo(LocalTime::toUtc('2027-06-10 09:35'));
    $this->jordan = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00', name: 'Jordan A. Reyes');
    app(Documents::class)->issue(DocumentKind::Invoice, $this->jordan);
    $this->manager = manager(['name' => 'Casey Lin']);
});

it('shows documents, emails and the reports like Figma', function () {
    $this->actingAs($this->manager);

    visit('/admin/reservations/'.$this->jordan->number.'?tab=documents')->resize(1440, 1024)
        ->assertSee('Reservation Confirmation')->assertSee('Invoice & Payment Receipt')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p13-booking-documents');

    visit('/admin/reservations/'.$this->jordan->number.'?tab=emails')->resize(1440, 1024)
        ->assertSee('Booking confirmed')->assertSee('Preview')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p13-booking-emails');

    visit('/admin/documents')->resize(1440, 1024)
        ->assertSee('Invoice & Payment Receipt')->assertSee('Email')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p13-documents');

    visit('/admin/reports?range=month')->resize(1440, 1024)
        ->assertSee('Revenue')->assertSee('Bookings by source')->assertSee('Export CSV')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p13-reports');

    visit('/admin/vehicle-performance')->resize(1440, 1024)
        ->assertSee('Net per day')
        ->assertNoJavaScriptErrors()->wait(1)->assertNoAccessibilityIssues()->screenshot(true, 'p13-vehicle-performance');
});

it('records an airport handoff and shows the renter where the car is', function () {
    $vps = Location::firstWhere('code', 'vps');
    $this->jordan->update(['pickup_location_id' => $vps->id, 'return_location_id' => $vps->id, 'vehicle_id' => Vehicle::first()->id]);
    $driver = Driver::create(['customer_id' => $this->jordan->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Approved]);
    $this->jordan->drivers()->attach($driver, ['role' => 'main']);
    $this->jordan->agreements()->update(['status' => AgreementStatus::Signed, 'renter_signed_at' => now()]);
    $this->actingAs($this->manager);

    visit('/admin/reservations/'.$this->jordan->number.'?tab=delivery')->resize(1440, 1024)
        ->assertSee('Airport self-service pickup')
        ->fill('input[wire\\:model="handoff.parking"]', 'Short-term lot · row C, spot 14')
        ->fill('input[wire\\:model="handoff.color"]', 'Silver')
        ->fill('input[wire\\:model="handoff.key_spot"]', 'Lockbox on the driver-side rear wheel')
        ->fill('input[wire\\:model="handoff.key_code"]', '4821')
        ->click('Save and send welcome email')->wait(1)
        ->assertSee('Parked: Short-term lot · row C, spot 14')
        ->assertNoJavaScriptErrors()->assertNoAccessibilityIssues()->screenshot(true, 'p13-airport-handoff');

    app(ManageAccess::class)->grant($this->jordan);
    expect(app(AirportHandoffs::class)->isAirport($this->jordan->fresh()))->toBeTrue();
});
