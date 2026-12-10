<?php

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\AirportHandoffs;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\ReservationWorkspace;
use App\Mail\BookingEmail;
use App\Models\AirportHandoff;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/* Spec §15 airport self-service: three gates, then "Ready to deliver" (S06); saving the spot sends the welcome (C13) once; drop-off (C14) the day before return. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    $this->manager = manager(['email' => 'manager@example.com']);
    $this->r = managedBooking($this);
    $vps = Location::firstWhere('code', 'vps');
    $this->r->update(['pickup_location_id' => $vps->id, 'return_location_id' => $vps->id, 'vehicle_id' => Vehicle::first()->id]);
    $this->driver = Driver::create(['customer_id' => $this->r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Pending]);
    $this->r->drivers()->attach($this->driver, ['role' => 'main']);
    $this->handoffs = app(AirportHandoffs::class);
    $this->spot = ['parking' => 'Short-term lot · row C, spot 14', 'key_spot' => 'Lockbox on the driver-side rear wheel', 'key_code' => '4821'];
});

function kindSent(EmailKind $kind): int
{
    return Mail::sent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === $kind)->count();
}

function passGates(object $test): void
{
    $test->driver->update(['status' => DriverStatus::Approved]);
    $test->r->agreements()->update(['status' => AgreementStatus::Signed, 'renter_signed_at' => now()]);
}

it('waits for all three gates before staff can deliver', function (string $missing) {
    passGates($this);
    match ($missing) {
        'license' => $this->driver->update(['status' => DriverStatus::Pending]),
        'signed' => $this->r->agreements()->update(['status' => AgreementStatus::Waiting, 'renter_signed_at' => null]),
        'paid' => $this->r->update(['total_cents' => $this->r->total_cents + 1000]),
    };
    $r = $this->r->fresh();

    expect($this->handoffs->gates($r)[$missing])->toBeFalse()->and($this->handoffs->ready($r))->toBeFalse();
    $this->handoffs->checkReady($r);
    expect(kindSent(EmailKind::StaffReadyToDeliver))->toBe(0);
    expect(fn () => $this->handoffs->record($r, $this->spot, $this->manager))->toThrow(ValidationException::class);
    expect(kindSent(EmailKind::GoodToGo))->toBe(0);
})->with(['license', 'signed', 'paid']);

it('tells staff once when the car can be delivered', function () {
    passGates($this);
    $this->handoffs->checkReady($this->r->fresh());
    $this->handoffs->checkReady($this->r->fresh());

    expect(kindSent(EmailKind::StaffReadyToDeliver))->toBe(1);
});

it('sends the welcome email once when staff record the spot, keeping the code encrypted', function () {
    passGates($this);
    $this->handoffs->record($this->r->fresh(), $this->spot, $this->manager);
    $this->handoffs->record($this->r->fresh(), ['key_code' => '4822'] + $this->spot, $this->manager);

    $mails = Mail::sent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::GoodToGo);
    expect($mails)->toHaveCount(1);
    $m = $mails->first()->message;
    expect($m->heading)->toStartWith('Enjoy your vacation')
        ->and(collect($m->sections)->flatMap(fn ($s) => $s[1])->all())->toContain(['Parking', 'Short-term lot · row C, spot 14'], ['Code', '4821 · shown only in this email and your booking']);
    expect(DB::table('airport_handoffs')->value('key_code'))->not->toContain('482');
});

it('never runs for office pickups', function () {
    $office = Location::firstWhere('code', 'office');
    $this->r->update(['pickup_location_id' => $office->id, 'return_location_id' => $office->id]);
    passGates($this);

    expect($this->handoffs->isAirport($this->r->fresh()))->toBeFalse();
    $this->handoffs->checkReady($this->r->fresh());
    expect(kindSent(EmailKind::StaffReadyToDeliver))->toBe(0);
});

it('sends drop-off instructions the day before an airport return, once', function () {
    passGates($this);
    $this->handoffs->record($this->r->fresh(), $this->spot, $this->manager);
    $this->r->update(['status' => ReservationStatus::CheckedOut]);

    $this->travelTo(LocalTime::toUtc('2027-06-13 09:00'));
    $this->artisan('emails:reminders')->assertSuccessful();
    $this->artisan('emails:reminders')->assertSuccessful();

    expect(kindSent(EmailKind::AirportDropOff))->toBe(1);
    $m = Mail::sent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::AirportDropOff)->first()->message;
    expect($m->buttonLabel)->toBe('I dropped off the car');
});

it('lets staff record the handoff from the Delivery tab once the gates pass', function () {
    $this->actingAs(counterStaff());
    Livewire\Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])->set('tab', 'delivery')
        ->assertSee('License approved')->assertSee('Waiting')->assertDontSee('Save and send welcome email');

    passGates($this);
    Livewire\Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])->set('tab', 'delivery')
        ->set('handoff.parking', 'Short-term lot · row C, spot 14')->set('handoff.color', 'Silver')
        ->set('handoff.key_spot', 'Lockbox on the driver-side rear wheel')->set('handoff.key_code', '4821')
        ->call('recordHandoff')->assertHasNoErrors()->assertSee('Short-term lot · row C, spot 14');

    expect(kindSent(EmailKind::GoodToGo))->toBe(1)->and(AirportHandoff::first()->color)->toBe('Silver');
});

it('shows the renter where the car is in Manage My Booking, code included', function () {
    passGates($this);
    $this->handoffs->record($this->r->fresh(), $this->spot, $this->manager);

    $this->withSession(['manage.'.$this->r->number => now()->addHour()->getTimestamp()])
        ->get(route('manage.dashboard', ['number' => $this->r->number]))
        ->assertOk()->assertSee('Your car is at the airport')->assertSee('Short-term lot · row C, spot 14')->assertSee('4821');
});
