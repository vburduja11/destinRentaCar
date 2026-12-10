<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\PaymentsDeposits;
use App\Filament\Pages\ReturnCompare;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* Figma A12 "Payments & deposits — deposits held" (396:4521). */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-11 09:00'));
    setPolicy('money.deposit_default_cents', 25000);
    $this->reservation = bookingWithSavedCard($this, pickupUtc: LocalTime::toUtc('2027-06-11 10:00')->toDateTimeString());
});

it('lists today\'s pickups to place a deposit, and any staff member places it', function () {
    $this->actingAs($clerk = counterStaff());

    Livewire::test(PaymentsDeposits::class)
        ->assertSee('Payments & deposits')->assertSee('Card data stays with Stripe. We keep only brand, last 4 and expiry.')
        ->assertSeeInOrder(['Payments', 'Deposits held', 'Refunds', 'Failed'])
        ->assertSee('Place at pickup today')->assertSee('#DRC-10458')
        ->call('placeDeposit', $this->reservation->id)
        ->assertNotified('Deposit on hold · #DRC-10458')
        ->assertSeeInOrder(['Booking', 'Customer', 'Card', 'Hold', 'Expires', 'Actions'])
        ->assertSee('Visa •• 4242')->assertSee('$250.00')->assertSee('In 7 days')
        ->assertSee('Release')->assertDontSee('Capture</button>', false);

    expect($this->reservation->deposits()->sole()->placed_by)->toBe($clerk->id);
});

it('captures part of a deposit with a reason, from the Figma dialog', function () {
    $deposit = app(Deposits::class)->place($this->reservation);
    $this->actingAs(manager());

    Livewire::test(PaymentsDeposits::class)
        ->call('openCapture', $deposit->id)
        ->assertSee('Capture deposit · #DRC-10458')->assertSee('Hold $250.00 on Visa •• 4242')
        ->assertSee('Part of it')->assertSee('All of it')->assertSee('The rest of the hold is released automatically.')
        ->set('captureAmount', '78.21')
        ->call('capture')->assertHasErrors(['captureReason' => 'Write why part of the deposit is kept.'])
        ->set('captureReason', 'New scratch, front bumper · return inspection #3')
        ->call('capture')->assertHasNoErrors()
        ->assertNotified('Kept $78.21 · #DRC-10458');

    expect($deposit->fresh()->status)->toBe(DepositStatus::PartlyKept)->and($deposit->fresh()->kept_cents)->toBe(7821);
});

it('releases a deposit', function () {
    $deposit = app(Deposits::class)->place($this->reservation);
    $this->actingAs(owner());

    Livewire::test(PaymentsDeposits::class)->call('release', $deposit->id)->assertNotified('Deposit released · #DRC-10458');

    expect($deposit->fresh()->status)->toBe(DepositStatus::Released);
});

it('refunds a payment from the Payments tab', function () {
    $this->actingAs(manager());
    $payment = $this->reservation->payments()->sole();

    Livewire::test(PaymentsDeposits::class, ['tab' => 'payments'])
        ->assertSee('Booking')->assertSee('$322.50')
        ->call('openRefund', $payment->id)->assertSet('refundAmount', '322.50')
        ->set('refundAmount', '41.28')->set('refundReason', 'Returned a day early')
        ->call('refund')->assertHasNoErrors()->assertNotified('Refund $41.28 · Refunded')
        ->set('tab', 'refunds')->assertSee('Returned a day early')->assertSee('Refunded');

    expect($payment->refunds()->sole()->status)->toBe(RefundStatus::Succeeded);
});

it('lets counter staff release a hold, but keeping part of it and refunds stay with the Owner and Manager', function () {
    $deposit = app(Deposits::class)->place($this->reservation);
    $this->actingAs(counterStaff());

    Livewire::test(PaymentsDeposits::class)->call('openCapture', $deposit->id)->assertForbidden();
    Livewire::test(PaymentsDeposits::class)->call('openRefund', $this->reservation->payments()->sole()->id)->assertForbidden();
    Livewire::test(PaymentsDeposits::class)->call('release', $deposit->id)->assertNotified('Deposit released · #DRC-10458');
});

it('shows failed holds on the Failed tab', function () {
    $this->gateway->nextHold = 'declined';
    app(Deposits::class)->place($this->reservation);
    $this->actingAs(manager());

    Livewire::test(PaymentsDeposits::class, ['tab' => 'failed'])->assertSee('Deposit hold')->assertSee('Card declined');
});

it('settles the deposit from the return compare', function () {
    $deposit = app(Deposits::class)->place($this->reservation);
    $car = Vehicle::factory()->for($this->reservation->vehicleClass, 'vehicleClass')->create(['unit_number' => 'Unit 3']);
    $make = fn (InspectionKind $kind, Fuel $fuel) => Inspection::create([
        'reservation_id' => $this->reservation->id, 'vehicle_id' => $car->id, 'kind' => $kind, 'status' => InspectionStatus::Completed,
        'step' => 5, 'odometer' => 12480, 'fuel' => $fuel, 'cleanliness' => 'good', 'completed_at' => now(), 'checks' => [], 'conditions' => [],
    ]);
    $make(InspectionKind::Pickup, Fuel::Full);
    $return = $make(InspectionKind::Return, Fuel::Full);
    $this->reservation->update(['status' => ReservationStatus::Returned]);
    $this->reservation->lines()->create(['kind' => 'cleaning', 'stage' => 'return', 'label' => 'Cleaning', 'quantity' => 1, 'amount_cents' => 4500, 'inspection_id' => $return->id, 'source_key' => 'cleaning']);
    $this->actingAs(manager());

    Livewire::test(ReturnCompare::class, ['inspection' => $return->id])
        ->assertSee('Hold $250.00 on Visa •• 4242')->assertSee('Settling keeps $45.00 and releases $205.00')
        ->call('settleDeposit')->assertNotified('Deposit settled');

    expect($deposit->fresh()->kept_cents)->toBe(4500);
});

it('shows a Stripe problem as a notification, never an error page, and changes nothing', function () {
    $deposit = app(Deposits::class)->place($this->reservation);
    $this->actingAs(manager());
    $this->gateway->failNext = 'resource_missing';

    Livewire::test(PaymentsDeposits::class)
        ->call('openCapture', $deposit->id)
        ->set('captureMode', 'all')
        ->set('captureReason', 'Car returned with a cracked mirror')
        ->call('capture')
        ->assertOk()
        ->assertNotified('Stripe did not do that');

    expect($deposit->fresh()->status)->toBe(DepositStatus::Held)
        ->and($deposit->fresh()->kept_cents)->toBe(0)
        ->and($this->reservation->payments()->where('purpose', 'deposit_kept')->exists())->toBeFalse();
});
