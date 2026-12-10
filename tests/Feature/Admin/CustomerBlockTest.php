<?php

use App\Domain\Customers\CustomerBlocks;
use App\Domain\Delivery\Place;
use App\Domain\Payments\Checkout;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\TripRequest;
use App\Filament\Pages\CustomerProfile;
use App\Filament\Pages\Customers;
use App\Models\Customer;
use App\Models\Location;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/* QA item 14: block / unblock a customer. A blocked customer cannot book online or by phone until unblocked. */

beforeEach(function () {
    paymentsWorld($this);
    $this->customer = Customer::create(['name' => 'Jordan A. Reyes', 'email' => 'jordan.a.reyes@example.com']);
});

it('lets a manager block a customer with a reason, shown on the profile and logged', function () {
    $this->actingAs($manager = manager());

    Livewire::test(CustomerProfile::class, ['customer' => $this->customer->id])
        ->assertSee('Block customer')
        ->set('blockReason', 'Returned the car with smoke damage twice')
        ->call('block')->assertHasNoErrors()->assertNotified('Jordan A. Reyes is blocked')
        ->assertSee('Blocked')->assertSee('Returned the car with smoke damage twice')->assertSee('Unblock');

    $c = $this->customer->fresh();
    expect($c->blocked_at)->not->toBeNull()->and($c->blocked_by)->toBe($manager->id)
        ->and(Activity::query()->where('subject_type', $c->getMorphClass())->where('subject_id', $c->id)->where('description', 'Customer blocked: Returned the car with smoke damage twice')->exists())->toBeTrue();
});

it('marks a blocked customer in the Customers list', function () {
    app(CustomerBlocks::class)->block($this->customer, manager(), 'Unpaid damage');
    $this->actingAs(manager());

    Livewire::test(Customers::class)->assertSeeInOrder(['Jordan A. Reyes', 'Blocked']);
});

it('needs a reason to block', function () {
    $this->actingAs(manager());

    Livewire::test(CustomerProfile::class, ['customer' => $this->customer->id])
        ->set('blockReason', '  ')->call('block')->assertHasErrors('blockReason');
    expect($this->customer->fresh()->blocked_at)->toBeNull();
});

it('does not let counter staff block or unblock', function () {
    expect(fn () => app(CustomerBlocks::class)->block($this->customer, counterStaff(), 'Reason'))->toThrow(AuthorizationException::class);

    $this->actingAs(counterStaff());
    Livewire::test(CustomerProfile::class, ['customer' => $this->customer->id])->assertDontSee('Block customer');
});

it('stops a blocked customer booking online and by phone, and lets them back once unblocked', function () {
    $manager = manager();
    app(CustomerBlocks::class)->block($this->customer, $manager, 'Unpaid damage');

    expect(fn () => app(Checkout::class)->start(holdFor($this), new Renter('Jordan A. Reyes', 'Jordan.A.Reyes@example.com', null)))
        ->toThrow(ValidationException::class, 'We can’t take this booking online. Please call us.');

    $office = Place::location(Location::firstWhere('code', 'office'));
    expect(fn () => app(PhoneBookings::class)->book(
        TripRequest::fromLocal($this->mustang, '2027-06-20 10:00', '2027-06-22 10:00', $office, $office),
        new Renter('Jordan A. Reyes', 'jordan.a.reyes@example.com', null), $manager))
        ->toThrow(ValidationException::class, 'Jordan A. Reyes is blocked: Unpaid damage. Unblock them in their profile first.');

    app(CustomerBlocks::class)->unblock($this->customer->fresh(), $manager);
    expect($this->customer->fresh()->blocked_at)->toBeNull()
        ->and(app(Checkout::class)->start(holdFor($this, '2027-06-25 10:00', '2027-06-27 10:00'), new Renter('Jordan A. Reyes', 'jordan.a.reyes@example.com', null))->id)->toStartWith('pi_fake_')
        ->and(Activity::query()->where('subject_id', $this->customer->id)->where('description', 'Customer unblocked')->exists())->toBeTrue();
});
