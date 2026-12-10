<?php

use App\Domain\Delivery\Place;
use App\Domain\Emails\EmailKind;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Filament\Pages\Agreements;
use App\Filament\Pages\CustomerProfile;
use App\Filament\Pages\Customers;
use App\Filament\Pages\ReservationWorkspace;
use App\Filament\Pages\SignAtCounter;
use App\Mail\BookingEmail;
use App\Models\Document;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Location;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/* Figma A05 "Booking workspace" (386:2174) and A10b "Customer profile" (395:4044). */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    $this->gateway = app(PaymentGateway::class);
    $office = Place::location(Location::firstWhere('code', 'office'));
    $trip = TripRequest::fromLocal($this->mustang, '2027-06-11 10:00', '2027-06-14 10:00', $office, $office);
    $this->phone = app(PhoneBookings::class)->book($trip, new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());
});

it('shows a phone booking awaiting payment with its next step, progress and linked records', function () {
    $this->actingAs(counterStaff());
    $owed = Money::format($this->phone->total_cents);

    Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])
        ->assertSee('#'.$this->phone->number)->assertSee('Awaiting payment')->assertSee('Phone')
        ->assertSee('Take payment · '.$owed)
        ->assertSeeInOrder(['Booked', 'License OK', 'Paid', 'Signed', 'Out', 'Returned', 'Closed'])
        ->assertSeeInOrder(['Pay on this iPad', 'Send pay link', 'Record cash', 'Start pickup'])
        ->assertSeeInOrder(['Overview', 'Customer', 'Vehicle', 'Drivers', 'Extras', 'Payments', 'Deposit', 'Delivery', 'Inspections', 'Agreements', 'Documents', 'Emails', 'Activity'])
        ->assertSee('Linked to this booking')->assertSee('Rental agreement')->assertSee('Not signed')
        ->assertSee(CustomerProfile::getUrl(['customer' => $this->phone->customer_id]), false)
        ->assertSee($owed.' to pay');
});

it('sends a pay link and logs it', function () {
    $this->actingAs(counterStaff());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])
        ->call('sendPayLink')->assertNotified('Pay link sent to sam.ortiz@example.com')
        ->assertSee('pay link sent')
        ->set('tab', 'activity')->assertSee('Pay link sent')->assertSee('Casey Lin');

    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::PayLink);
});

it('takes payment on the iPad: the booking is confirmed once Stripe says paid', function () {
    $this->actingAs(counterStaff());
    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])
        ->call('payHere')->assertDispatched('open-modal', id: 'pay-here');

    $this->gateway->pay($this->phone->payments()->where('purpose', 'balance')->sole()->stripe_payment_intent_id);
    $page->call('paid')->assertNotified('Paid in full · #'.$this->phone->number)->assertSee('Paid in full');

    expect($this->phone->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

it('approves a change request from the booking', function () {
    setPolicy('booking.instant_changes', false);
    $r = managedBooking($this, '2027-07-01 10:00', '2027-07-03 10:00', name: 'Jordan A. Reyes');
    $changes = app(BookingChanges::class);
    $changes->save($changes->quoteDates($r, CarbonImmutable::instance(LocalTime::toUtc('2027-07-01 10:00')), CarbonImmutable::instance(LocalTime::toUtc('2027-07-04 10:00'))));
    $this->actingAs(counterStaff());

    Livewire::test(ReservationWorkspace::class, ['number' => $r->number])
        ->assertSee('Change requested online')->assertSee('Change requested')
        ->call('approveChange')->assertNotified('Change approved and applied')
        ->assertDontSee('Change requested online');

    expect($r->changes()->sole()->status)->toBe(ChangeStatus::Applied);
});

it('cancels with a reason; with rule 10 unset no refund goes automatically', function () {
    $r = managedBooking($this, '2027-07-01 10:00', '2027-07-03 10:00', name: 'Jordan A. Reyes');
    $this->actingAs(manager());

    Livewire::test(ReservationWorkspace::class, ['number' => $r->number])
        ->assertSee('The cancellation refund rule (rule 10) is not set')
        ->call('cancelBooking')->assertHasErrors(['cancelReason' => 'Write why the booking is cancelled.'])
        ->set('cancelReason', 'Renter called: plans changed')
        ->call('cancelBooking')->assertNotified('Booking cancelled · #'.$r->number);

    expect($r->fresh()->status)->toBe(ReservationStatus::Cancelled)->and($r->refunds()->count())->toBe(0);
});

it('opens each tab with links to the record and back', function () {
    $this->actingAs(counterStaff());
    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number]);

    $page->set('tab', 'agreements')->assertSee('Rental agreement RA-')->assertSee(Agreements::getUrl(), false);
    $page->set('tab', 'deposit')->assertSee('The deposit hold is placed at pickup.');
    $page->set('tab', 'delivery')->assertSee('No delivery');
});

it('lists customers and shows a profile with masked ID details, logging a reveal', function () {
    $driver = Driver::create(['customer_id' => $this->phone->customer_id, 'name' => 'Sam R. Ortiz', 'dob' => '1990-04-02', 'license_number' => 'O123456789012', 'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18', 'status' => 'approved']);
    $this->phone->drivers()->attach($driver->id, ['role' => 'main']);
    $this->actingAs(manager());

    Livewire::test(Customers::class)->assertSee('Sam R. Ortiz')->assertSee(CustomerProfile::getUrl(['customer' => $this->phone->customer_id]), false);

    Livewire::test(CustomerProfile::class, ['customer' => $this->phone->customer_id])
        ->assertSee('Sam R. Ortiz')->assertSee('#'.$this->phone->number)->assertSee(ReservationWorkspace::getUrl(['number' => $this->phone->number]), false)
        ->assertSee('ID details · masked')->assertSee('9012')->assertDontSee('O123456789012')
        ->call('reveal')->assertSee('O123456789012');

    expect(Activity::query()->where('description', 'ID details shown on the customer profile')->count())->toBe(1);
});

it('links back to the booking from its agreement, payments and deposits pages', function () {
    $this->actingAs(manager());
    $url = ReservationWorkspace::getUrl(['number' => $this->phone->number]);
    $agreement = $this->phone->agreements()->sole();

    Livewire::withQueryParams(['agreement' => $agreement->id])->test(Agreements::class)->assertSee($url, false);
    $this->get(SignAtCounter::getUrl(['agreement' => $agreement->id]))->assertOk()->assertSee($url, false);
});

it('lists the booking documents with view and download links, and regenerates a new version', function () {
    Storage::fake('documents');
    $this->actingAs(counterStaff());

    $page = Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])->set('tab', 'documents')
        ->assertSee('Reservation Confirmation')->assertSee('Invoice & Payment Receipt')->assertSee('Not issued yet');

    $page->call('issueDocument', 'invoice')->assertSee('INV-'.substr($this->phone->number, 4).'-1')->assertSee('v1');
    $page->call('issueDocument', 'invoice')->assertSee('v2');

    $doc = Document::where('kind', 'invoice')->latest('version')->first();
    expect($doc->version)->toBe(2)->and($doc->created_by)->not->toBeNull();
    $page->assertSee(route('admin.document', $doc), false);
    expect(Activity::where('description', 'like', 'Invoice & Payment Receipt v2 issued%')->exists())->toBeTrue();
});

it('lists the emails sent for the booking with a preview of exactly what went out', function () {
    $this->actingAs(counterStaff());
    app(PayLinks::class)->send($this->phone, manager());
    $log = EmailLog::where('kind', 'c12')->firstOrFail();

    Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])->set('tab', 'emails')
        ->assertSee('Pay link')->assertSee('sam.ortiz@example.com')->assertSee(route('admin.email', $log), false);
    $this->get(route('admin.email', $log))->assertOk()->assertSee('Pay to confirm your booking')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
});

it('emails a document to the renter from the Documents tab', function () {
    Storage::fake('documents');
    $this->actingAs(counterStaff());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->phone->number])->set('tab', 'documents')
        ->call('emailDocument', 'confirmation');

    Mail::assertSent(BookingEmail::class, fn ($m) => $m->kind === EmailKind::BookingConfirmed && $m->hasTo('sam.ortiz@example.com'));
});
