<?php

use App\Domain\Delivery\Place;
use App\Domain\Emails\EmailKind;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\Counter;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\NewBooking;
use App\Filament\Pages\ReservationWorkspace;
use App\Mail\BookingEmail;
use App\Models\Addon;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/* Figma A01 Dashboard, A02 Counter, A04 New booking, A06 Calendar. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Vehicle::factory()->count(2)->for($this->mustang, 'vehicleClass')->create();
    $this->travelTo(LocalTime::toUtc('2027-06-11 09:35'));
    $this->jordan = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00', name: 'Jordan A. Reyes');
    $office = Place::location(Location::firstWhere('code', 'office'));
    $this->sam = app(PhoneBookings::class)->book(TripRequest::fromLocal($this->mustang, '2027-06-11 11:30', '2027-06-18 11:30', $office, $office), new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());
    $this->riley = managedBooking($this, '2027-06-11 13:00', '2027-06-12 13:00', name: 'Riley J. Brooks');
    $this->riley->update(['status' => ReservationStatus::CheckedOut, 'pickup_at' => LocalTime::toUtc('2027-06-08 13:00'), 'return_at' => LocalTime::toUtc('2027-06-11 13:00')]);
});

it('greets, shows the next pickup with its checks, today\'s numbers, schedule and queues', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Dashboard::class)
        ->assertSee('Good morning, Casey')->assertSee('Friday, June 11, 2027')
        ->assertSee('Next up · pickup at 10:00 AM · in 25 minutes')->assertSee('Jordan A. Reyes')->assertSee('#'.$this->jordan->number)
        ->assertSee('Paid in full')->assertSee('No license yet')->assertSee('Not signed yet')
        ->assertSeeInOrder(['Pickups today', 'Returns today', 'Out now', 'Needs you'])
        ->assertSeeInOrder(['10:00 AM', 'Jordan A. Reyes', '11:30 AM', 'Sam R. Ortiz', '1:00 PM', 'Riley J. Brooks'])
        ->assertSeeInOrder(['Licenses to review', 'Awaiting payment', 'Change requests', 'Deposits expiring in 48 h', 'Failed payments', 'Unsigned agreements', 'Overdue returns', 'Inspections to finish']);
});

it('lists today\'s customers at the counter with the right next step', function () {
    $this->actingAs(counterStaff());

    Livewire::test(Counter::class)
        ->assertSee('Pickups · 2')->assertSee('Returns · 1')->assertSee('All today · 3')
        ->assertSeeInOrder(['10:00 AM', 'Jordan A. Reyes', 'Start pickup', '11:30 AM', 'Sam R. Ortiz', 'Awaiting payment', 'Take payment'])
        ->assertSee(ReservationWorkspace::getUrl(['number' => $this->sam->number, 'pay' => 1]), false)
        ->set('tab', 'returns')->assertSee('Riley J. Brooks')->assertSee('Start return')->assertDontSee('Sam R. Ortiz');
});

it('opens the payment dialog when the workspace is opened to take payment', function () {
    $this->actingAs(counterStaff());

    Livewire::withQueryParams(['pay' => 1])->test(ReservationWorkspace::class, ['number' => $this->sam->number])
        ->assertDispatched('open-modal', id: 'pay-here');
});

it('shows one row per car with bookings on it, and moves a booking to a free car', function () {
    $units = Vehicle::query()->where('vehicle_class_id', $this->mustang->id)->orderBy('id')->get();
    $this->riley->update(['vehicle_id' => $units[0]->id]);
    $this->actingAs(manager());

    Livewire::test(Calendar::class)
        ->assertSee('One row per car. Drag a booking to another car: we re-check it is free first.')
        ->assertSee('Jun 9 – 15, 2027')->assertSee('Fri 11 · today')
        ->assertSee($units[0]->unit_number)->assertSee('Riley J. Brooks · out')
        ->assertSee('Not assigned yet')->assertSee('Sam R. Ortiz · not paid')
        ->call('move', $this->jordan->id, $units[1]->id)->assertNotified('#'.$this->jordan->number.' is on '.$units[1]->unit_number)
        ->call('move', $this->sam->id, $units[1]->id)->assertNotified($units[1]->unit_number.' is booked then (#'.$this->jordan->number.').')
        ->call('shift', 1)->assertSee('Jun 16 – 22, 2027');

    expect($this->jordan->fresh()->vehicle_id)->toBe($units[1]->id)->and($this->sam->fresh()->vehicle_id)->toBeNull();
});

it('books a phone renter in five steps at online prices, then sends the pay link', function () {
    $this->actingAs(counterStaff());

    $page = Livewire::test(NewBooking::class)
        ->assertSee('How did this booking come in?')
        ->set('pickupAt', '2027-06-20T10:00')->set('returnAt', '2027-06-23T10:00')
        ->call('next')->assertHasNoErrors()->assertSet('step', 2)
        ->call('next')->assertHasErrors('classId')
        ->set('classId', $this->mustang->id)->call('next')->assertSet('step', 3)
        ->call('setQty', $this->cooler->id, 1)->call('next')->assertSet('step', 4)
        ->call('next')->assertHasErrors(['renter.name', 'renter.email', 'renter.phone'])
        ->set('renter', ['name' => 'Morgan Patel', 'email' => 'Morgan.Patel@example.com', 'phone' => '(555) 555-0101'])
        ->call('next')->assertSet('step', 5)
        ->assertSee('Price check')->assertSee('Same rules as online')->assertSee('Rental total')
        ->set('payBy', 'link')->call('book');

    $r = Reservation::query()->latest('id')->firstOrFail();
    $page->assertRedirect(ReservationWorkspace::getUrl(['number' => $r->number]));
    expect($r->status)->toBe(ReservationStatus::PendingPayment)->and($r->source)->toBe('phone')
        ->and($r->customer->email)->toBe('morgan.patel@example.com')->and($r->addons()->count())->toBe(1);
    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::PayLink && str_contains((string) $m->message->buttonLabel, Money::format($r->total_cents)));
    expect(Money::format($r->total_cents))->toStartWith('$');
});

it('refuses dates in the past', function () {
    $this->actingAs(counterStaff());

    Livewire::test(NewBooking::class)->set('pickupAt', '2027-06-01T10:00')->set('returnAt', '2027-06-03T10:00')
        ->call('next')->assertHasErrors('pickupAt')->assertSet('step', 1);
});

it('offers every active extra on a staff booking, showing "Price to be confirmed" when it has no price yet', function () {
    $this->actingAs(manager());
    Addon::factory()->create(['name' => 'Cooler', 'price_cents' => null, 'is_active' => true]);
    Addon::factory()->create(['name' => 'Child seat', 'price_cents' => 1200, 'is_active' => true]);

    Livewire::test(NewBooking::class)->set('step', 3)
        ->assertSee('Cooler')->assertSee('Price to be confirmed')->assertSee('Child seat')->assertSee('$12.00');
});
