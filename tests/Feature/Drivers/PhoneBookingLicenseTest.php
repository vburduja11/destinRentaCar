<?php

use App\Domain\Delivery\Place;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ManageAccess;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\TripRequest;
use App\Filament\Pages\ReservationWorkspace;
use App\Livewire\Manage\AddLicense;
use App\Models\Location;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/* Owner, Dec 10: phone and walk-in bookings have no driver yet. The renter sends the license and insurance card
   from Manage My Booking, or staff add them at the counter. Either way staff still check them by hand. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Storage::fake('licenses');
    $office = Place::location(Location::firstWhere('code', 'office'));
    $this->phone = app(PhoneBookings::class)->book(TripRequest::fromLocal($this->mustang, '2027-06-11 10:00', '2027-06-14 10:00', $office, $office),
        new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());
    $this->details = ['name' => 'Sam R. Ortiz', 'dob' => '1990-04-02', 'number' => 'O123-456-78-901-0', 'state' => 'Florida, USA',
        'expires' => '2030-04-02', 'address' => '12 Sample St', 'city' => 'Miramar Beach', 'homeState' => 'Florida, USA', 'zip' => '32550', 'insurer' => 'Sample Mutual', 'policy' => 'POL-555-1234', 'insuranceExpires' => '2027-12-31'];
});

it('asks the renter of a phone booking for the license on Manage My Booking', function () {
    app(ManageAccess::class)->grant($this->phone);

    $this->get(route('manage.dashboard', $this->phone->number))->assertOk()->assertSee('Send your license')
        ->assertSee(route('manage.license', $this->phone->number), false);
});

it('lets the renter send the license and insurance card, then staff check it', function () {
    app(ManageAccess::class)->grant($this->phone);

    $c = Livewire::test(AddLicense::class, ['number' => $this->phone->number])->set('driver', $this->details);
    uploadPhoto($c, 'licensePhoto');
    uploadPhoto($c, 'insurancePhoto', 'card.png');
    $c->set('consent', true)->call('save')->assertHasNoErrors()->assertRedirect(route('manage.dashboard', $this->phone->number));

    $driver = $this->phone->drivers()->first();
    expect($driver->pivot->role)->toBe('main')->and($driver->status)->toBe(DriverStatus::Pending)
        ->and($driver->customer_id)->toBe($this->phone->customer_id)
        ->and($driver->policy_number)->toBe('POL-555-1234')->and($driver->insurance_expires->toDateString())->toBe('2027-12-31')
        ->and($driver->images()->pluck('kind')->sort()->values()->all())->toBe(['insurance', 'license']);
});

it('checks the details like the online booking does', function () {
    app(ManageAccess::class)->grant($this->phone);

    Livewire::test(AddLicense::class, ['number' => $this->phone->number])
        ->set('driver', ['expires' => '2027-06-12'] + $this->details)->call('save')
        ->assertHasErrors(['driver.expires', 'licensePhoto', 'consent']);
    expect($this->phone->drivers()->count())->toBe(0);
});

it('lets staff add the license and photos at the counter from the booking', function () {
    $this->actingAs(counterStaff());

    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])->set('tab', 'drivers')
        ->assertSee('No driver yet')->assertSee('Add the renter’s license')->set('intake', $this->details);
    uploadPhoto($page, 'intakeLicense');
    uploadPhoto($page, 'intakeInsurance');
    $page->call('addMainDriver')->assertHasNoErrors()->assertSee('Sam R. Ortiz · Main driver');

    expect($this->phone->drivers()->first()->status)->toBe(DriverStatus::Pending);
});

it('does not add a second main driver', function () {
    $this->actingAs(counterStaff());
    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])->set('intake', $this->details);
    uploadPhoto($page, 'intakeLicense');
    uploadPhoto($page, 'intakeInsurance');
    $page->call('addMainDriver')->assertHasNoErrors();

    $page->set('intake', $this->details);
    uploadPhoto($page, 'intakeLicense');
    uploadPhoto($page, 'intakeInsurance');
    $page->call('addMainDriver')->assertHasErrors('intake');
    expect($this->phone->drivers()->count())->toBe(1);
});

it('puts what the renter still has to do first, marked as needed', function () {
    app(ManageAccess::class)->grant($this->phone);

    $this->get(route('manage.dashboard', $this->phone->number))->assertOk()
        ->assertSeeInOrder(['Manage your booking', 'Send your license', 'Needed before pickup', 'Receipts']);
});

it('offers the unpaid balance as a step the renter still has to do', function () {
    app(ManageAccess::class)->grant($this->phone);

    $this->get(route('manage.dashboard', $this->phone->number))->assertOk()
        ->assertSeeInOrder(['Manage your booking', 'Pay the balance', 'Needed before pickup', 'Receipts'])
        ->assertSee(route('manage.pay', $this->phone->number), false);
});
