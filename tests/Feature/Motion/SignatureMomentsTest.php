<?php

use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Manage\ManageAccess;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TodayBoard;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ReturnCompare;
use App\Livewire\Manage\Dashboard as ManageDashboard;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

/*
| D7 "Signature moments" (Figma 469:858, approved Dec 9) that were specified but not built (Figma check, Dec 10):
| booked celebration, beach-time countdown, wave loader, fuel needle, day done, KPI count-up.
*/

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Storage::fake('inspections');
});

it('celebrates a new booking: confetti, the car driving across and a drawn check, all decorative', function () {
    $r = managedBooking($this);

    $this->get(URL::signedRoute('booking.confirmed', $r->number))->assertOk()
        ->assertSee('data-moment="booked"', false)
        ->assertSee('class="drc-confetti', false)
        ->assertSee('drc-booked-car', false)
        ->assertSee('drc-check-draw', false)
        ->assertSee('See you on the Emerald Coast');
});

it('counts the days to beach time on Manage My Booking, and stops once the trip starts', function () {
    $this->travelTo(LocalTime::toUtc('2027-06-08 18:00'));
    $r = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00');
    app(ManageAccess::class)->grant($r);

    Livewire::test(ManageDashboard::class, ['number' => $r->number])
        ->assertSee('3 days to beach time')->assertSee('data-moment="beach-countdown"', false);

    $this->travelTo(LocalTime::toUtc('2027-06-10 09:00'));
    app(ManageAccess::class)->grant($r);
    Livewire::test(ManageDashboard::class, ['number' => $r->number])->assertSee('Tomorrow is beach time');

    $this->travelTo(LocalTime::toUtc('2027-06-11 08:00'));
    app(ManageAccess::class)->grant($r);
    Livewire::test(ManageDashboard::class, ['number' => $r->number])->assertSee('Today is beach time');

    $r->update(['status' => ReservationStatus::CheckedOut]);
    app(ManageAccess::class)->grant($r);
    Livewire::test(ManageDashboard::class, ['number' => $r->number])->assertDontSee('beach time');
});

it('shows the wave loader with a plain-words status instead of a spinner while paying', function () {
    $this->get(route('book'))->assertOk();

    expect(file_get_contents(resource_path('views/livewire/booking/steps/payment.blade.php')))
        ->toContain('<x-site::wave-loader')->not->toContain('animate-spin');
    expect(view('site.partials.wave-loader', ['label' => 'Checking with your bank…'])->render())
        ->toContain('data-moment="wave-loader"')->toContain('Checking with your bank…')->toContain('role="status"');
});

it('swings the fuel needle to the level found on the return compare', function () {
    $this->actingAs(counterStaff());
    $car = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['odometer' => 100, 'tank_gallons' => 16]);
    $r = managedBooking($this);
    $r->update(['vehicle_id' => $car->id, 'status' => ReservationStatus::CheckedOut]);
    $make = fn (InspectionKind $kind, Fuel $fuel) => Inspection::create(['reservation_id' => $r->id, 'vehicle_id' => $car->id, 'kind' => $kind,
        'status' => InspectionStatus::Completed, 'step' => 5, 'odometer' => 100, 'fuel' => $fuel, 'cleanliness' => 'good', 'completed_at' => now(), 'checks' => [], 'conditions' => []]);
    $make(InspectionKind::Pickup, Fuel::Full);
    $return = $make(InspectionKind::Return, Fuel::Quarter);

    Livewire::test(ReturnCompare::class, ['inspection' => $return->id])
        ->assertSee('data-moment="fuel-needle"', false)
        ->assertSee('--needle: -45deg', false)
        ->assertSee('Fuel gauge at 1/4', false);
});

it('says the day is done once the last return of the day is checked in', function () {
    $car = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create();
    $r = managedBooking($this, '2027-06-11 10:00', '2027-06-14 15:00');
    $this->travelTo(LocalTime::toUtc('2027-06-14 16:00'));
    $r->update(['vehicle_id' => $car->id, 'status' => ReservationStatus::CheckedOut]);
    $this->actingAs(counterStaff());

    expect(app(TodayBoard::class)->dayDone())->toBeFalse();
    Livewire::test(Dashboard::class)->assertDontSee('All returns checked in');

    $r->update(['status' => ReservationStatus::Returned]);
    Inspection::create(['reservation_id' => $r->id, 'vehicle_id' => $car->id, 'kind' => InspectionKind::Return, 'status' => InspectionStatus::Completed,
        'step' => 5, 'odometer' => 100, 'fuel' => Fuel::Full, 'cleanliness' => 'good', 'completed_at' => now(), 'checks' => [], 'conditions' => []]);

    expect(app(TodayBoard::class)->dayDone())->toBeTrue();
    Livewire::test(Dashboard::class)->assertSee('All returns checked in')->assertSee('data-moment="day-done"', false);
});

it('counts the dashboard numbers up once, keeping the real number for screen readers', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Dashboard::class)
        ->assertSee('class="drc-count"', false)
        ->assertSee('style="--to: 0"', false);
});
