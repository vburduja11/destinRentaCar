<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Reservations\BookingStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Driver;
use App\Support\LocalTime;

/* One status for staff on every list (Figma A03 status column, A05 header). */

beforeEach(function () {
    paymentsWorld($this);
    $this->r = managedBooking($this);
});

function mainDriver(object $test, DriverStatus $status): void
{
    $d = Driver::create(['name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R1', 'license_state' => 'Florida, USA', 'license_expires' => '2030-01-01', 'status' => $status]);
    $test->r->drivers()->attach($d->id, ['role' => 'main']);
}

it('reads a paid, approved, unsigned booking as Unsigned, then Confirmed once signed', function () {
    mainDriver($this, DriverStatus::Approved);
    expect(BookingStatus::for($this->r->fresh())->label)->toBe('Unsigned');

    $this->r->agreements()->update(['status' => 'signed']);
    expect(BookingStatus::for($this->r->fresh()))->label->toBe('Confirmed')->tone->toBe('brand');
});

it('puts the license check before signing', function () {
    mainDriver($this, DriverStatus::Pending);
    expect(BookingStatus::for($this->r->fresh()))->label->toBe('License review')->tone->toBe('warning');
});

it('shows money owed first', function () {
    $this->r->update(['status' => ReservationStatus::PendingPayment]);
    expect(BookingStatus::for($this->r->fresh()))->label->toBe('Awaiting payment')->tone->toBe('error');
});

it('shows a change request waiting for staff', function () {
    mainDriver($this, DriverStatus::Approved);
    $this->r->changes()->create(['kind' => 'dates', 'status' => ChangeStatus::Requested, 'payload' => [], 'quote' => [], 'old_total_cents' => 1, 'new_total_cents' => 2, 'difference_cents' => 1]);
    expect(BookingStatus::for($this->r->fresh())->label)->toBe('Change requested');
});

it('tells out from overdue, and shows the end states', function () {
    $this->r->update(['status' => ReservationStatus::CheckedOut]);
    expect(BookingStatus::for($this->r->fresh())->label)->toBe('Out now');

    $this->travelTo(LocalTime::toUtc('2027-06-14 11:00'));
    expect(BookingStatus::for($this->r->fresh()))->label->toBe('Overdue')->tone->toBe('error');

    $this->r->update(['status' => ReservationStatus::Returned]);
    expect(BookingStatus::for($this->r->fresh())->label)->toBe('Returned');
    $this->r->update(['status' => ReservationStatus::Cancelled]);
    expect(BookingStatus::for($this->r->fresh())->label)->toBe('Cancelled');
});
