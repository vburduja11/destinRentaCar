<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Manage\ManageAccess;
use App\Domain\Reservations\ReservationStatus;
use App\Livewire\Manage\AddDriverExtras;
use App\Livewire\Manage\CancelBooking;
use App\Livewire\Manage\ChangeDates;
use App\Livewire\Manage\Dashboard;
use App\Livewire\Manage\FindBooking;
use App\Livewire\Manage\ReplacePhoto;
use App\Mail\ManageBookingCode;
use App\Mail\ManageBookingLink;
use App\Models\Driver;
use App\Models\Location;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/* Manage My Booking pages (spec §4.3, Figma 334:897 … 336:876). */

beforeEach(function () {
    paymentsWorld($this);
    setPolicy('business.phone', '(555) 010-0199');
    $this->reservation = managedBooking($this);
    RateLimiter::clear('manage-find:127.0.0.1');
    Mail::fake();
});

function grant(object $test): void
{
    app(ManageAccess::class)->grant($test->reservation);
}

it('emails a secure link when the number and email match', function () {
    Livewire::test(FindBooking::class)
        ->set('number', 'drc '.substr($this->reservation->number, 4))
        ->set('email', 'Jordan.A.Reyes@example.com')
        ->call('sendLink')
        ->assertSet('state', 'sent')
        ->assertSee('a secure link is on its way');

    Mail::assertSent(ManageBookingLink::class, fn ($m) => $m->hasTo('jordan.a.reyes@example.com') && str_contains($m->url, '/open?'));
});

it('gives the same answer for a wrong email, and sends nothing', function () {
    Livewire::test(FindBooking::class)
        ->set('number', $this->reservation->number)->set('email', 'someone@example.com')
        ->call('sendLink')
        ->assertSet('state', 'sent');

    Mail::assertNothingSent();
});

it('says when a booking number does not exist', function () {
    Livewire::test(FindBooking::class)
        ->set('number', 'DRC-999999')->set('email', 'jordan.a.reyes@example.com')
        ->call('sendLink')
        ->assertSet('state', 'not_found')
        ->assertSee('We could not find that booking');
});

it('stops after five tries for 15 minutes', function () {
    $c = Livewire::test(FindBooking::class)->set('number', $this->reservation->number)->set('email', 'x@example.com');
    foreach (range(1, 5) as $i) {
        $c->call('startOver')->set('email', 'x@example.com')->call('sendLink');
    }
    $c->call('startOver')->set('email', 'jordan.a.reyes@example.com')->call('sendLink')
        ->assertSet('state', 'too_many')->assertSee('Too many tries');
    Mail::assertNothingSent();
});

it('opens the booking with the emailed 6-digit code', function () {
    $c = Livewire::test(FindBooking::class)
        ->set('number', $this->reservation->number)->set('email', 'jordan.a.reyes@example.com')
        ->call('sendCode')
        ->assertSet('state', 'code')
        ->assertSee('j•••@example.com');

    $code = null;
    Mail::assertSent(ManageBookingCode::class, function ($m) use (&$code) {
        $code = $m->code;

        return true;
    });

    $c->set('code', $code === '000000' ? '111111' : '000000')->call('verify')->assertHasErrors('code');
    $c->set('code', $code)->call('verify')->assertRedirect(route('manage.dashboard', $this->reservation->number));
    expect(app(ManageAccess::class)->granted($this->reservation->number))->toBeTrue();
});

it('opens from the signed link only', function () {
    $url = app(ManageAccess::class)->link($this->reservation, 30);

    $this->get(route('manage.open', $this->reservation->number))->assertForbidden();
    $this->get($url)->assertRedirect(route('manage.dashboard', $this->reservation->number));
    $this->get(route('manage.dashboard', $this->reservation->number))->assertOk()->assertSee('Your Mustang trip, Jun 11 to Jun 14');
});

it('sends people without access back to Find booking', function () {
    $this->get(route('manage.dashboard', $this->reservation->number))
        ->assertRedirect(route('booking.manage', ['number' => $this->reservation->number]));
    $this->get(route('manage.cancel', $this->reservation->number))->assertRedirect();
});

it('shows the trip, payments and deposit on the dashboard', function () {
    grant($this);

    Livewire::test(Dashboard::class, ['number' => $this->reservation->number])
        ->assertSee('Confirmed')
        ->assertSee('Paid in full')
        ->assertSee('Rental paid')
        ->assertSee('Visa ending 4242')
        ->assertSee('Fri, Jun 11 · 10:00 AM')
        ->assertSee('Security deposit')
        ->assertSee('Change dates')
        ->assertSee('Add a driver')
        ->assertDontSee('Cancel booking'); // rule 10 not set: call us instead
});

it('extends the trip and pays the difference', function () {
    grant($this);

    Livewire::test(ChangeDates::class, ['number' => $this->reservation->number])
        ->assertDontSee('The car is free for your new dates')
        ->call('quickExtend', 1)
        ->assertSee('The car is free for your new dates')
        ->assertSee('Was · 3 days')
        ->assertSee('Now · 4 days')
        ->assertSee('and confirm')
        ->call('save')
        ->assertRedirect(route('manage.dashboard', $this->reservation->number));

    expect($this->reservation->fresh()->days)->toBe(4)
        ->and(LocalTime::format($this->reservation->fresh()->return_at, 'M j'))->toBe('Jun 15');
});

it('turns the button into "Send request" when instant changes are off', function () {
    setPolicy('booking.instant_changes', false);
    grant($this);

    Livewire::test(ChangeDates::class, ['number' => $this->reservation->number])
        ->call('quickExtend', 2)->assertSee('Send request')
        ->call('save')->assertRedirect();

    expect($this->reservation->changes()->sole()->status)->toBe(ChangeStatus::Requested);
});

it('adds an extra, paid in full', function () {
    grant($this);

    Livewire::test(AddDriverExtras::class, ['number' => $this->reservation->number, 'only' => 'extras'])
        ->assertSet('withDriver', false)
        ->call('add', $this->cooler->id)
        ->assertSee('Cooler')
        ->call('save')
        ->assertRedirect(route('manage.dashboard', $this->reservation->number));

    expect($this->reservation->fresh()->addons()->sole()->quantity)->toBe(1);
});

it('adds a driver with license photos, sent to the staff check queue', function () {
    setPolicy('drivers.additional_driver_fee_cents', 1500);
    setPolicy('drivers.additional_driver_fee_per', 'day');
    grant($this);

    $c = Livewire::test(AddDriverExtras::class, ['number' => $this->reservation->number])
        ->set('driver', ['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'number' => 'S000-000-00-000-0', 'state' => 'Florida, USA', 'expires' => '2030-02-02'])
        ->set('consent', true);
    uploadPhoto($c, 'licensePhoto');
    uploadPhoto($c, 'insurancePhoto', 'insurance.png');
    $c->call('save')->assertHasNoErrors()->assertRedirect();

    $driver = $this->reservation->fresh()->drivers()->wherePivot('role', 'additional')->sole();
    expect($driver->name)->toBe('Sam R. Ortiz')
        ->and($driver->status)->toBe(DriverStatus::Pending)
        ->and($driver->images()->count())->toBe(2)
        ->and($this->reservation->fresh()->balanceCents())->toBe(0);
});

it('checks the new driver before charging anything', function () {
    grant($this);

    Livewire::test(AddDriverExtras::class, ['number' => $this->reservation->number])
        ->call('save')
        ->assertHasErrors(['driver.name', 'licensePhoto', 'consent']);

    expect($this->reservation->payments()->count())->toBe(1);
});

it('cancels with the rule 10 refund shown first', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    grant($this);

    Livewire::test(CancelBooking::class, ['number' => $this->reservation->number])
        ->assertSee('back to Visa ending 4242')
        ->assertSee('Keep my booking')
        ->set('reason', 'Plans changed')
        ->call('cancel')
        ->assertRedirect(route('manage.dashboard', $this->reservation->number));

    expect($this->reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('asks people to call while the cancellation rule is not set', function () {
    grant($this);

    Livewire::test(CancelBooking::class, ['number' => $this->reservation->number])
        ->assertSee('Call us to cancel')
        ->assertDontSee('Keep my booking');
});

it('lets an airport renter tap "Car dropped off" on return day', function () {
    $vps = Location::firstWhere('code', 'vps') ?? Location::create(['code' => 'vps', 'name' => 'Destin–Fort Walton Beach Airport (VPS)', 'is_active' => true]);
    $this->reservation->update(['return_location_id' => $vps->id, 'status' => ReservationStatus::CheckedOut]);
    grant($this);

    Livewire::test(Dashboard::class, ['number' => $this->reservation->number])->assertDontSee('wire:click="droppedOff"', false);

    $this->travelTo(LocalTime::toUtc('2027-06-14 09:00'));
    grant($this); // access lasts a few hours
    Livewire::test(Dashboard::class, ['number' => $this->reservation->number])
        ->assertSee('Car dropped off')
        ->call('droppedOff');

    expect($this->reservation->fresh()->dropped_off_at)->not->toBeNull();
});

it('takes a new license photo and sends it back for checking', function () {
    $driver = Driver::create(['name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Florida, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::NeedsPhoto]);
    $this->reservation->drivers()->attach($driver->id, ['role' => 'main']);
    grant($this);

    Livewire::test(Dashboard::class, ['number' => $this->reservation->number])->assertSee('Needs a new photo')->assertSee('Upload license photo');

    $c = Livewire::test(ReplacePhoto::class, ['number' => $this->reservation->number, 'driver' => $driver->public_id]);
    uploadPhoto($c, 'licensePhoto');
    $c->call('save')->assertHasNoErrors()->assertRedirect();

    expect($driver->fresh()->status)->toBe(DriverStatus::Pending)->and($driver->images()->count())->toBe(1);
});

it('tells the renter when Stripe cannot refund, and keeps the booking', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    grant($this);
    $this->gateway->failNext = 'api_error';

    Livewire::test(CancelBooking::class, ['number' => $this->reservation->number])
        ->call('cancel')
        ->assertHasErrors('cancel')
        ->assertSee('Stripe could not do that right now');

    expect($this->reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($this->reservation->refunds()->count())->toBe(0);
});
