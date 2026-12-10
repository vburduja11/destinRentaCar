<?php

use App\Domain\Deposits\DepositStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\Counter;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| QA BUG-02: the car leaves only when the booking is paid in full, every driver's license is approved
| (rule 23), the agreement is signed and the deposit is held when rule 5 places it at pickup. The check is
| in Inspections::start(), so no screen can skip it. The Owner may go ahead anyway with a written reason.
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-11 14:30');
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create();
    setPolicy('money.deposit_timing', 'at_pickup');
    $this->booking = fn (array $skip = []) => readyForPickup(reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', '2027-06-11 15:00')->reservation, $skip);
});

function startPickup(Reservation $r, $by, ?string $reason = null): Inspection
{
    return app(Inspections::class)->start($r, InspectionKind::Pickup, $by, $reason);
}

function refusal(Closure $start): string
{
    try {
        $start();
    } catch (ValidationException $e) {
        return (string) collect($e->errors())->flatten()->first();
    }

    return 'not refused';
}

it('starts the pickup when everything is done', function () {
    expect(startPickup(($this->booking)(), counterStaff())->kind)->toBe(InspectionKind::Pickup);
});

it('refuses a booking that is not paid in full', function () {
    $r = ($this->booking)(['paid']);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('Not paid in full ($322.50 still owed)')
        ->and(Inspection::count())->toBe(0);
});

it('refuses a booking still awaiting payment', function () {
    $r = ($this->booking)();
    $r->update(['status' => ReservationStatus::PendingPayment]);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('Not paid in full');
});

it('refuses a booking with no driver', function () {
    $r = ($this->booking)(['drivers']);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('No driver with an approved license yet');
});

it('rule 23: an unapproved license is checked at the counter first', function () {
    setPolicy('drivers.unapproved_at_pickup', 'check_at_counter');
    $r = ($this->booking)();
    $r->drivers()->first()->update(['status' => DriverStatus::Pending]);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('License not approved for Jordan A. Reyes (check it now in Driver approval)');
});

it('rule 23: an unapproved license blocks the pickup when the owner chose so', function () {
    setPolicy('drivers.unapproved_at_pickup', 'block_pickup');
    $r = ($this->booking)();
    $r->drivers()->first()->update(['status' => DriverStatus::NeedsPhoto]);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('License not approved for Jordan A. Reyes (no pickup until approved)');
});

it('refuses an unsigned agreement', function () {
    $r = ($this->booking)(['signed']);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('Agreement not signed yet');
});

it('rule 5 at pickup: refuses until the deposit hold is placed', function () {
    $r = ($this->booking)(['deposit']);

    expect(refusal(fn () => startPickup($r, counterStaff())))->toContain('Deposit hold not placed yet');
});

it('rule 5 at booking: no deposit check at pickup', function () {
    setPolicy('money.deposit_timing', 'at_booking');

    expect(startPickup(($this->booking)(['deposit']), counterStaff()))->toBeInstanceOf(Inspection::class);
});

it('lists every missing step in one message', function () {
    $r = reservationWithAgreement('DRC-10459', 'Sam R. Ortiz')->reservation;

    expect(refusal(fn () => startPickup($r, counterStaff())))
        ->toBe('Not ready for pickup: Not paid in full ($322.50 still owed); No driver with an approved license yet; Agreement not signed yet; Deposit hold not placed yet.');
});

it('lets the owner go ahead anyway with a written reason, logged', function () {
    $owner = owner();
    $r = ($this->booking)(['signed']);

    $inspection = startPickup($r, $owner, 'Renter signs the paper copy, tablet broken');

    $log = Activity::query()->where('description', 'Pickup started anyway')->sole();
    expect($inspection->kind)->toBe(InspectionKind::Pickup)
        ->and($log->causer_id)->toBe($owner->id)
        ->and($log->subject_id)->toBe($r->id)
        ->and($log->properties['reason'])->toBe('Renter signs the paper copy, tablet broken')
        ->and($log->properties['missing'])->toBe(['Agreement not signed yet']);
});

it('refuses the override without a reason', function () {
    $r = ($this->booking)(['signed']);

    expect(refusal(fn () => startPickup($r, owner(), '  ')))->toBe('Write why the pickup goes ahead anyway.');
});

it('refuses the override for anyone but the owner', function () {
    $r = ($this->booking)(['signed']);

    expect(refusal(fn () => startPickup($r, manager(), 'Manager wants to')))->toBe('Only the owner can start a pickup anyway.')
        ->and(Inspection::count())->toBe(0);
});

it('refuses a direct Counter call for an unpaid booking (the QA reproduction)', function () {
    $r = ($this->booking)(['paid']);

    Livewire::actingAs(counterStaff())->test(Counter::class)->call('start', $r->id, 'pickup');

    expect(Inspection::count())->toBe(0);
});

it('refuses the workspace Start pickup too, and offers the owner the override', function () {
    $r = ($this->booking)(['signed']);

    Livewire::actingAs(counterStaff())->test(ReservationWorkspace::class, ['number' => $r->number])
        ->call('startPickup')
        ->assertDontSee('Start pickup anyway');
    expect(Inspection::count())->toBe(0);

    Livewire::actingAs(owner())->test(ReservationWorkspace::class, ['number' => $r->number])
        ->assertSee('Not ready for pickup')
        ->assertSee('Agreement not signed yet')
        ->assertSee('Start pickup anyway')
        ->set('overrideReason', 'Signed on paper, scanned later')
        ->call('startPickupAnyway');
    expect(Inspection::count())->toBe(1);
});

it('fixes the deposit from the workspace: "Place deposit hold" puts it on and clears the gate', function () {
    $r = ($this->booking)(['deposit']);
    $r->customer->update(['stripe_customer_id' => 'cus_fake_jordan']);
    $r->update(['deposit_payment_method_id' => 'pm_fake_visa']);   // a deposit card saved on Manage My Booking

    Livewire::actingAs(counterStaff())->test(ReservationWorkspace::class, ['number' => $r->number])
        ->assertSee('Deposit hold not placed yet')
        ->assertSee('Place deposit hold')
        ->call('placeDeposit')
        ->assertNotified('Deposit on hold · #'.$r->number)
        ->assertDontSee('Not ready for pickup');

    expect($r->deposits()->where('status', DepositStatus::Held)->exists())->toBeTrue();
});

it('gives every missing step its own fix: take payment, check the license, sign the agreement', function () {
    $r = ($this->booking)(['paid', 'signed']);
    $r->drivers()->update(['status' => DriverStatus::Pending]);

    Livewire::actingAs(counterStaff())->test(ReservationWorkspace::class, ['number' => $r->number])
        ->assertSee('Not paid in full')->assertSee('Take payment')
        ->assertSee('License not approved for '.$r->drivers()->first()->name)->assertSee('Check license')
        ->assertSee('Agreement not signed yet')->assertSee('Sign at the counter');
});
