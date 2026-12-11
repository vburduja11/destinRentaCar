<?php

use App\Domain\Drivers\DriverChecks;
use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Emails\EmailKind;
use App\Domain\Inspections\PickupReadiness;
use App\Domain\Manage\ManageAccess;
use App\Domain\Reservations\ReservationStatus;
use App\Livewire\Manage\ReplacePhoto;
use App\Mail\BookingEmail;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| fix/input-validation · staff side: no approving a document that has run out, the nightly check of approved
| documents for upcoming trips, and insurance at the pickup gate. Trip: Jun 11–14 2027; today Jun 1 2027.
*/

beforeEach(function () {
    seedSettings();
    $this->seed([FleetCatalogSeeder::class, RoleSeeder::class]);
    owner(['email' => 'owner@example.com']);
    Storage::fake('licenses');
    Mail::fake();
    $this->travelTo('2027-06-01 14:00');
});

function tripDriver(array $driver = [], DriverStatus $status = DriverStatus::Pending, string $number = 'DRC-20001'): Driver
{
    $customer = Customer::firstOrCreate(['email' => 'jordan-a-reyes@example.com'], ['name' => 'Jordan A. Reyes', 'phone' => '+18505550142']);
    $r = Reservation::create([
        'number' => $number, 'status' => ReservationStatus::Confirmed, 'source' => 'web', 'customer_id' => $customer->id,
        'vehicle_class_id' => VehicleClass::first()->id, 'pickup_at' => '2027-06-11 15:00', 'return_at' => '2027-06-14 15:00',
        'days' => 3, 'subtotal_cents' => 30000, 'tax_cents' => 2250, 'total_cents' => 32250, 'quote' => [],
    ]);
    $d = Driver::create($driver + [
        'customer_id' => $customer->id, 'name' => 'Jordan A. Reyes', 'email' => $customer->email, 'dob' => '1990-04-02',
        'address' => '1 Example St, Destin, FL', 'license_number' => 'R123-456-789', 'license_state' => 'Florida, USA',
        'license_expires' => '2030-01-01', 'insurer' => 'Example Mutual', 'policy_number' => 'EM-9988', 'insurance_expires' => '2027-12-31',
        'status' => $status, 'submitted_at' => now()->subHour(),
    ]);
    $r->drivers()->attach($d, ['role' => 'main']);
    app(LicenseImageStore::class)->store($d, 'license', UploadedFile::fake()->createWithContent('l.jpg', photoBytes()));
    app(LicenseImageStore::class)->store($d, 'insurance', UploadedFile::fake()->createWithContent('i.jpg', photoBytes()));

    return $d->fresh();
}

function approveAll(Driver $d): void
{
    app(DriverReview::class)->approve($d, owner(), array_keys(app(DriverReview::class)->checklist()));
}

it('lets staff approve documents that stay valid past the trip', function () {
    $d = tripDriver();
    approveAll($d);
    expect($d->fresh()->status)->toBe(DriverStatus::Approved);
});

it('refuses to approve an expired license or one that ends before the trip does', function (string $expires, string $message) {
    $d = tripDriver(['license_expires' => $expires]);
    expect(fn () => approveAll($d))->toThrow(ValidationException::class, $message);
    expect($d->fresh()->status)->toBe(DriverStatus::Pending);
})->with([
    'expired' => ['2027-05-31', 'The license has expired.'],
    'ends mid-trip' => ['2027-06-12', 'The license ends before the trip does (booking #DRC-20001).'],
]);

it('refuses to approve when the renter\'s insurance has ended, ends mid-trip, or has no end date yet', function (?string $ends, string $message) {
    $d = tripDriver(['insurance_expires' => $ends]);
    expect(fn () => approveAll($d))->toThrow(ValidationException::class, $message);
})->with([
    'expired' => ['2027-05-01', 'The insurance has expired.'],
    'ends mid-trip' => ['2027-06-13', 'The insurance ends before the trip does (booking #DRC-20001).'],
    'no end date' => [null, 'Enter the insurance end date from the card first.'],
]);

it('marks approved documents that end before an upcoming trip as expired, emails the renter and tells staff', function () {
    $ok = tripDriver(status: DriverStatus::Approved, number: 'DRC-20001');
    $license = tripDriver(['license_expires' => '2027-06-12'], DriverStatus::Approved, 'DRC-20002');
    $insurance = tripDriver(['insurance_expires' => '2027-06-14'], DriverStatus::Approved, 'DRC-20003');

    $this->artisan('documents:check-expiry')->expectsOutputToContain('2 drivers marked expired')->assertSuccessful();

    expect($ok->fresh()->status)->toBe(DriverStatus::Approved)
        ->and($license->fresh()->status)->toBe(DriverStatus::Expired)->and($license->fresh()->review_flags)->toBe(['license_expired'])
        ->and($insurance->fresh()->status)->toBe(DriverStatus::Expired)->and($insurance->fresh()->review_flags)->toBe(['insurance_expired']);

    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::DocumentExpired && $m->hasTo('jordan-a-reyes@example.com')
        && str_contains($m->message->intro, 'Your license ends on Jun 12, 2027, before your trip ends'));
    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::StaffDocumentExpired);

    // Running again the same night does not email twice.
    $this->artisan('documents:check-expiry')->assertSuccessful();
    expect(Mail::sent(BookingEmail::class, fn ($m) => $m->kind === EmailKind::DocumentExpired))->toHaveCount(2);
});

it('lets the renter send the new card and date, which goes back to the check queue', function () {
    $d = tripDriver(['license_expires' => '2027-06-12'], DriverStatus::Approved, 'DRC-20002');
    $this->artisan('documents:check-expiry');

    app(ManageAccess::class)->grant($d->reservations()->first());
    Livewire::test(ReplacePhoto::class, ['number' => 'DRC-20002', 'driver' => $d->public_id])
        ->assertSee('Your license ends before your trip does.')
        ->set('expires', '2027-06-13')->photo('licensePhoto', 'new.jpg')->call('save')
        ->assertHasErrors(['expires' => DriverChecks::LICENSE_ENDS])
        ->set('expires', '2032-01-01')->call('save')->assertHasNoErrors();

    expect($d->fresh()->status)->toBe(DriverStatus::Pending)
        ->and($d->fresh()->license_expires->toDateString())->toBe('2032-01-01')
        ->and($d->fresh()->review_flags)->toBeNull();
});

it('keeps the car until the renter\'s insurance is on file and runs past the trip', function () {
    $d = tripDriver(['insurance_expires' => '2027-06-13'], DriverStatus::Approved);
    $r = $d->reservations()->first();

    expect(app(PickupReadiness::class)->steps($r))->toHaveKey('insurance')
        ->and(app(PickupReadiness::class)->steps($r)['insurance'])->toBe('Insurance for Jordan A. Reyes ends before the trip does');

    $d->update(['insurance_expires' => '2027-12-31']);
    expect(app(PickupReadiness::class)->steps($r))->not->toHaveKey('insurance');

    $d->images()->where('kind', 'insurance')->delete();
    expect(app(PickupReadiness::class)->steps($r)['insurance'])->toBe('No insurance card on file for Jordan A. Reyes');
});
