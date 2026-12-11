<?php

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\Place;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Payments\Checkout;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\HoldManager;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Domain\Settings\Policy;
use App\Domain\Settings\RuleField;
use App\Domain\Settings\SettingType;
use App\Enums\StaffRole;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Agreement;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\BusinessSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\ZipCodeSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
| Feature and Browser tests run against the MySQL `testing` database
| (see phpunit.xml). Never SQLite.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Storage::fake('documents'))   // issued PDFs never land in the real storage folder
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)
    ->in('Unit');

/* Real parallel processes need committed rows, so these tests truncate instead of rolling back. */
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/** A staff user with the given role. Seeds roles if needed. */
function staff(StaffRole $role, array $attributes = []): User
{
    if (! Role::where('name', $role->value)->exists()) {
        (new RoleSeeder)->run();
    }

    return User::factory()->create($attributes)->assignRole($role->value);
}

function owner(array $attributes = []): User
{
    return staff(StaffRole::Owner, $attributes + ['name' => 'Jordan A. Reyes']);
}

function manager(array $attributes = []): User
{
    return staff(StaffRole::Manager, $attributes + ['name' => 'Sam R. Ortiz']);
}

function counterStaff(array $attributes = []): User
{
    return staff(StaffRole::CounterStaff, $attributes + ['name' => 'Casey Lin']);
}

function agency(array $attributes = []): User
{
    return staff(StaffRole::Agency, $attributes + ['name' => 'Agency Admin']);
}

function seedSettings(): void
{
    (new SettingsSeeder)->run();
}

/** Settings plus the fleet, places, sample prices and business hours the public pages need. */
function seedSite(): void
{
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
    (new BusinessSampleSeeder)->run();
}

/** A valid example value for any rule field (test helper, never shown to people). */
function sampleValueFor(RuleField $field): mixed
{
    return match ($field->type) {
        SettingType::Money => 1000,
        SettingType::Integer, SettingType::Duration => $field->min ?? 1,
        SettingType::Percent => 500,
        SettingType::Boolean => false,
        SettingType::Choice => array_key_first($field->options),
        SettingType::MultiChoice => [array_key_first($field->options)],
        SettingType::Text => 'Example text for tests.',
    };
}

/** Sets one rule value for a test (the stored value only; the status is left alone). */
function setPolicy(string $key, mixed $value): void
{
    Setting::where('key', $key)->firstOrFail()->update(['value' => $value]);
    app(Policy::class)->flush();
}

/** Phase 6 test world: settings, fleet, one Mustang, a priced cooler with stock, Stripe webhook secret. */
function paymentsWorld(object $test): void
{
    Storage::fake('licenses');
    seedSettings();
    $test->seed(FleetCatalogSeeder::class);
    $test->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    setPolicy('money.sales_tax_bps', 750);
    setPolicy('booking.addon_pricing', 'per_day');
    config(['services.stripe.webhook_secret' => 'whsec_test_secret', 'services.stripe.key' => 'pk_test_fake']);
    $test->mustang = VehicleClass::firstWhere('slug', 'ford-mustang');
    Vehicle::factory()->for($test->mustang, 'vehicleClass')->create();
    $test->cooler = Addon::firstWhere('slug', 'cooler');
    $test->cooler->update(['price_cents' => 1000]);
    AddonUnit::factory()->for($test->cooler)->count(2)->create();
}

/** @param array<int, int> $addons */
function holdFor(object $test, string $pickup = '2027-06-11 10:00', string $return = '2027-06-14 10:00', array $addons = []): ReservationHold
{
    $office = Place::location(Location::firstWhere('code', 'office'));

    return app(HoldManager::class)->place(
        TripRequest::fromLocal($test->mustang, $pickup, $return, $office, $office, $addons),
        'session-test',
    );
}

/** A Stripe-Signature header for a payload, the way Stripe signs webhooks. */
function stripeSignature(string $payload, string $secret = 'whsec_test_secret'): string
{
    $t = time();

    return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, $secret);
}

/**
 * Real JPEG or PNG bytes for upload tests: a readable "card" (stripes and blocks, a little different every call, so
 * front, back and insurance card never count as the same picture), 1200 × 800 by default (big enough to read).
 */
function photoBytes(string $name = 'license.jpg', int $width = 1200, int $height = 800, bool $blank = false): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 110));
    if (! $blank) {
        for ($i = 0; $i < 24; $i++) {
            $c = (int) imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagefilledrectangle($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $c);
        }
    }
    ob_start();
    str_ends_with($name, '.png') ? imagepng($image) : imagejpeg($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

/**
 * Hands a component a finished Livewire upload, as the browser's upload request would. Livewire's own upload() test
 * helper copies files with storeAs, which reaches the component as an empty file here, so this writes the bytes
 * into the temporary upload disk itself and finishes the upload with a signed path.
 */
function uploadPhoto(Testable $component, string $property, string $name = 'license.jpg', ?string $bytes = null): Testable
{
    $config = FileUploadConfiguration::class;
    $file = Str::random(40).'.bin';
    $bytes ??= photoBytes($name);
    // Tests travel in time; Livewire would sweep "day-old" temporary uploads, including this one.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    if (config('filesystems.disks.'.$config::disk()) === null) {
        Storage::fake($config::disk());       // once per test: faking again would wipe earlier photos
        config(['filesystems.disks.'.$config::disk() => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/'.$config::disk())]]);
    }
    $disk = Storage::disk($config::disk());
    $disk->put($config::path($file), $bytes);
    $disk->put($config::path($file.'.json'), (string) json_encode(['name' => $name, 'type' => 'application/octet-stream', 'size' => strlen($bytes), 'hash' => $file]));

    return $component->call('_finishUpload', $property, [TemporaryUploadedFile::signPath($file)], false);
}

// ->photo('licensePhoto', 'license.jpg') on a Livewire test: see uploadPhoto().
Testable::macro('photo', function (string $property, string $name = 'license.jpg', ?string $bytes = null) {
    /** @var Testable $this */
    return uploadPhoto($this, $property, $name, $bytes);
});

/** A confirmed booking (no payment) with its agreement waiting to sign. Needs the fleet catalogue seeded. */
function reservationWithAgreement(string $number, string $name, string $pickupUtc = '2027-06-11 15:00'): Agreement
{
    $customer = Customer::create(['name' => $name, 'email' => str($name)->slug().'@example.com']);
    $reservation = Reservation::create([
        'number' => $number, 'status' => ReservationStatus::Confirmed, 'source' => 'web', 'customer_id' => $customer->id,
        'vehicle_class_id' => VehicleClass::firstWhere('slug', 'ford-mustang')->id, 'pickup_at' => $pickupUtc, 'return_at' => CarbonImmutable::parse($pickupUtc)->addDays(3),
        'days' => 3, 'subtotal_cents' => 30000, 'tax_cents' => 2250, 'total_cents' => 32250, 'quote' => [],
    ]);

    return app(AgreementIssuer::class)->issue($reservation);
}

/**
 * Phase 10: a confirmed booking paid with a saved card (Stripe customer + payment method), as after checkout.
 * The fake gateway is bound for the test and returned.
 */
function bookingWithSavedCard(object $test, string $number = 'DRC-10458', string $name = 'Jordan A. Reyes', string $pickupUtc = '2027-06-11 15:00'): Reservation
{
    $test->gateway ??= new FakePaymentGateway;   // one gateway per test, however many bookings
    app()->instance(PaymentGateway::class, $test->gateway);
    $reservation = reservationWithAgreement($number, $name, $pickupUtc)->reservation;
    $reservation->customer->update(['stripe_customer_id' => 'cus_fake_'.str($number)->slug('')]);
    $reservation->payments()->create([
        'customer_id' => $reservation->customer_id, 'purpose' => 'booking', 'method' => 'card', 'status' => PaymentStatus::Succeeded,
        'amount_cents' => $reservation->total_cents, 'idempotency_key' => 'res:'.$number.':booking:test', 'stripe_payment_intent_id' => 'pi_fake_booking_'.str($number)->slug(''),
        'stripe_payment_method_id' => 'pm_fake_saved', 'card_brand' => 'visa', 'card_last4' => '4242', 'paid_at' => now(),
    ]);

    return $reservation->fresh();
}

/**
 * Phase 11: a booking paid through the real checkout (Phase 6 world), so a change re-prices from the same
 * calculator. Mustang 3 days at the class rate, 7.5% tax from paymentsWorld; the saved card is on the payment.
 *
 * @param  array<int, int>  $addons
 */
function managedBooking(object $test, string $pickup = '2027-06-11 10:00', string $return = '2027-06-14 10:00', array $addons = [], string $name = 'Jordan A. Reyes'): Reservation
{
    $intent = app(Checkout::class)->start(holdFor($test, $pickup, $return, $addons), new Renter($name, str($name)->slug('.').'@example.com', '(555) 010-0142'));
    $test->gateway = app(PaymentGateway::class);
    $test->gateway->pay($intent->id);

    return app(PaymentRecorder::class)->succeeded($test->gateway->retrievePaymentIntent($intent->id));
}

/**
 * Makes a booking ready to hand over (QA BUG-02 gate): paid in full, every driver approved (a main driver is
 * added when there is none), the agreement signed and a deposit hold placed. Pass what to leave undone.
 *
 * @param  list<'paid'|'drivers'|'signed'|'deposit'>  $skip
 */
function readyForPickup(Reservation $reservation, array $skip = []): Reservation
{
    if (! in_array('paid', $skip, true) && ($owed = $reservation->balanceCents()) > 0) {
        $reservation->payments()->create([
            'customer_id' => $reservation->customer_id, 'purpose' => 'booking', 'method' => 'card', 'status' => PaymentStatus::Succeeded,
            'amount_cents' => $owed, 'idempotency_key' => 'res:'.$reservation->number.':ready:'.Str::random(6), 'paid_at' => now(),
        ]);
    }
    if ($reservation->status === ReservationStatus::PendingPayment && ! in_array('paid', $skip, true)) {
        $reservation->update(['status' => ReservationStatus::Confirmed]);
    }
    if (! in_array('drivers', $skip, true)) {
        if ($reservation->drivers()->doesntExist()) {
            $driver = Driver::create([
                'customer_id' => $reservation->customer_id, 'name' => $reservation->customer?->name ?? 'Jordan A. Reyes', 'dob' => '1990-04-18',
                'license_number' => 'D000-0000-0000', 'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18', 'status' => DriverStatus::Approved,
            ]);
            $reservation->drivers()->attach($driver, ['role' => 'main']);
        }
        $reservation->drivers()->get()->each(fn (Driver $d) => $d->update(['status' => DriverStatus::Approved, 'reviewed_at' => now()]));
        // Every booking needs the renter's own insurance on file, running past the trip (fix/input-validation).
        $main = $reservation->drivers()->wherePivot('role', 'main')->first();
        if ($main !== null && ! in_array('insurance', $skip, true)) {
            $main->update(['insurer' => $main->insurer ?? 'Example Mutual', 'insurance_expires' => $reservation->return_at->addYear()->toDateString()]);
            if ($main->images()->where('kind', 'insurance')->doesntExist()) {
                $main->images()->create(['kind' => 'insurance', 'path' => 'test/insurance-'.$main->id.'.webp', 'size' => 1, 'width' => 1200, 'height' => 800]);
            }
        }
    }
    if (! in_array('signed', $skip, true)) {
        $agreement = $reservation->agreements()->first() ?? app(AgreementIssuer::class)->issue($reservation);
        $agreement->update(['status' => AgreementStatus::Signed, 'renter_signed_at' => now()]);
    }
    if (! in_array('deposit', $skip, true) && ! $reservation->deposits()->where('status', DepositStatus::Held)->exists()) {
        $reservation->deposits()->create([
            'attempt' => (int) $reservation->deposits()->max('attempt') + 1, 'status' => DepositStatus::Held, 'amount_cents' => 25000,
            'idempotency_key' => 'res:'.$reservation->number.':deposit:ready:'.Str::random(6), 'stripe_payment_intent_id' => 'pi_fake_deposit_'.Str::random(10),
            'placed_at' => now(), 'expires_at' => now()->addDays(6),
        ]);
    }

    return $reservation->fresh();
}
