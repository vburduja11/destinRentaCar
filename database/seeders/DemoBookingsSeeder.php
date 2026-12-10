<?php

namespace Database\Seeders;

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Delivery\Place;
use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\Refunds;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\Checkout;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\Renter;
use App\Domain\Payments\StripePaymentGateway;
use App\Domain\Reservations\HoldManager;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Enums\StaffRole;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Local only: fictional bookings at every stage, so each screen has something to show — trips that are
 * done, out today, due back, picking up tomorrow, upcoming, changed online, cancelled. Everything goes
 * through the real booking, inspection and deposit code, with the clock moved to when each step would
 * have happened.
 *
 * With Stripe TEST keys, payments are real test-mode payments on Stripe's test Visa, so capture,
 * release and refund work on them in the admin. Without keys, the in-memory fake is used.
 */
class DemoBookingsSeeder extends Seeder
{
    private PaymentGateway $gateway;

    private User $staff;

    public function run(PaymentGateway $gateway): void
    {
        if (! app()->environment('local') || Reservation::query()->exists() || ! Vehicle::query()->exists()) {
            return;
        }
        $this->staff = User::role(StaffRole::Manager->value)->first() ?? User::query()->firstOrFail();
        $usable = match (true) {
            $gateway instanceof StripePaymentGateway => $gateway->isTestMode(),   // never with live keys
            $gateway instanceof FakePaymentGateway => true,
            default => false,
        };
        if (! $usable) {
            return;
        }
        $this->gateway = $gateway;
        if ($gateway instanceof StripePaymentGateway) {
            // Stripe keeps idempotency keys for 24 hours and ours are built from booking numbers and row ids,
            // so a second seed the same day would replay the first one's keys and fail. Start them somewhere new.
            $start = random_int(20000, 89999);
            DB::table('sequences')->updateOrInsert(['name' => 'booking'], ['next' => $start, 'created_at' => now(), 'updated_at' => now()]);
            foreach (['customers', 'reservations', 'payments', 'deposits', 'refunds'] as $table) {
                DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = {$start}");
            }
        }
        // Emails go through the real steps and are kept in the email log (with their PDFs), but are not delivered.
        Mail::fake();
        Vehicle::query()->where('status', '!=', VehicleStatus::Maintenance)->update(['status' => VehicleStatus::Available]);

        $today = LocalTime::now()->startOfDay();
        $at = fn (int $days, string $time) => $today->copy()->addDays($days)->format('Y-m-d').' '.$time;
        $tonight = LocalTime::now()->addHour()->lessThan($today->copy()->setTime(21, 30)) ? $at(0, '21:30') : $at(1, '09:00');

        // All or nothing: a half-seeded day would be confusing. (Airport trips are left out while the
        // airport collection fees have no value; nothing is invented.)
        try {
            DB::transaction(function () use ($at, $tonight) {
                // Done: back a week ago, deposit released.
                $r = $this->book('Riley J. Brooks', 'toyota-camry', $at(-10, '10:00'), $at(-6, '10:00'), driver: DriverStatus::Approved, signedOnline: true);
                $this->pickUp($r, 'Unit 12', 12480, Fuel::Full);
                $this->returnCar($r, 12862, Fuel::Full);
                $this->clock($at(-5, '12:00'));
                app(Deposits::class)->release(app(Deposits::class)->current($r->fresh()), $this->staff, 'Car checked, no new damage');
                $r->vehicle?->update(['status' => VehicleStatus::Available]); // cleaned since

                // Back yesterday with a new scratch and less fuel: the return compare has charges to decide.
                $r = $this->book('Morgan Patel', 'ford-mustang', $at(-5, '10:00'), $at(-1, '10:00'), driver: DriverStatus::Approved);
                $this->pickUp($r, 'Unit 5', 20311, Fuel::Full);
                $this->returnCar($r, 20702, Fuel::Half, damage: true);

                // Out now. Jordan returns at the airport (self-service drop-off).
                $r = $this->book('Jordan A. Reyes', 'chrysler-pacifica', $at(-2, '10:00'), $at(3, '10:00'), driver: DriverStatus::Approved, signedOnline: true);
                $this->pickUp($r, 'Unit 4', 30520, Fuel::Full);
                $r = $this->book('Taylor M. Nguyen', 'titan-6-ev-golf-car', $at(-1, '10:00'), $at(1, '10:00'), driver: DriverStatus::Approved);
                $this->pickUp($r, 'Unit 21', 1204, Fuel::Full);
                $r = $this->book('Avery K. Johnson', 'jeep-wrangler', $at(-3, '10:00'), $at(0, '15:00'), driver: DriverStatus::Approved); // due back today
                $this->pickUp($r, 'Unit 16', 41877, Fuel::ThreeQuarter);

                // Picking up tonight or tomorrow, upcoming.
                $this->book('Logan B. Price', 'ford-mustang', $tonight, $at(3, '10:00'), driver: DriverStatus::Approved, signedOnline: true);
                $this->book('Drew P. Santos', 'ford-expedition-max', $at(1, '10:00'), $at(5, '10:00'), driver: DriverStatus::Approved, signedOnline: true);
                $this->book('Quinn L. Harper', 'mercedes-benz-c-class', $at(1, '11:00'), $at(3, '11:00'), driver: DriverStatus::Pending);
                $this->book('Ellis R. Moore', 'toyota-camry', $at(2, '12:00'), $at(5, '12:00'), driver: DriverStatus::Approved, signedOnline: true);
                $r = $this->book('Rowan E. Blake', 'ford-mustang', $at(4, '10:00'), $at(8, '10:00'), driver: DriverStatus::Approved);
                $this->extraDriver($r, 'Jamie T. Rivera', DriverStatus::NeedsPhoto);
                $this->book('Parker S. Wells', 'bentley-grand-tourer', $at(10, '09:00'), $at(11, '09:00'), driver: DriverStatus::Pending);

                // Booked, then extended by a day online (paid in full when saved).
                $r = $this->book('Sam R. Ortiz', 'ford-transit-passenger-xl', $at(6, '10:00'), $at(9, '10:00'), driver: DriverStatus::Approved);
                $this->clock($at(-1, '18:00'));
                app(BookingChanges::class)->save(app(BookingChanges::class)->quoteDates($r->fresh(), CarbonImmutable::instance($r->pickup_at), CarbonImmutable::instance(LocalTime::toUtc($at(10, '10:00')))));

                // A change asked for online and waiting for staff (as when rule 10 instant changes are off).
                $r = $this->book('Casey M. Ward', 'toyota-camry', $at(12, '10:00'), $at(14, '10:00'), driver: DriverStatus::Approved, signedOnline: true);
                $this->clock($at(0, '08:15'));
                $q = app(BookingChanges::class)->quoteDates($r->fresh(), CarbonImmutable::instance($r->pickup_at), CarbonImmutable::instance(LocalTime::toUtc($at(15, '10:00'))));
                $r->changes()->create(['kind' => 'dates', 'status' => ChangeStatus::Requested, 'payload' => $q->payload, 'quote' => $q->quote->toArray(),
                    'old_total_cents' => $q->oldTotal(), 'new_total_cents' => $q->newTotal(), 'difference_cents' => $q->difference()]);

                // Phone booking this morning: the car is kept, awaiting payment, pay link sent.
                $this->clock($at(0, '08:40'));
                $office = Place::location(Location::query()->where('code', 'office')->firstOrFail());
                $phone = app(PhoneBookings::class)->book(
                    TripRequest::fromLocal(VehicleClass::query()->where('slug', 'ford-transit-cargo')->firstOrFail(), $at(0, '16:30'), $at(4, '16:30'), $office, $office),
                    new Renter('Kris D. Lane', 'kris.lane@example.com', '(555) 555-0164'), $this->staff);
                app(PayLinks::class)->send($phone, $this->staff);

                // Cars already assigned to tomorrow's pickups, so the calendar shows them on their units.
                foreach (Reservation::query()->where('status', ReservationStatus::Confirmed)->whereNull('vehicle_id')->orderBy('pickup_at')->limit(3)->get() as $next) {
                    $unit = Vehicle::query()->where('vehicle_class_id', $next->vehicle_class_id)->where('status', VehicleStatus::Available)->orderBy('id')->first();
                    if ($unit !== null) {
                        try {
                            app(UnitAssignment::class)->assign($next, $unit, $this->staff);
                        } catch (ValidationException) {
                            // that unit is busy then; leave it for the counter
                        }
                    }
                }

                // Cancelled by staff, paid back in full.
                $r = $this->book('Jamie T. Rivera', 'toyota-camry', $at(8, '10:00'), $at(11, '10:00'), driver: DriverStatus::Approved);
                $this->clock($at(-1, '16:00'));
                app(Refunds::class)->refundBooking($r, $r->total_cents, 'Cancelled: plans changed', $this->staff);
                $r->update(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Plans changed']);
                foreach ($r->deposits as $deposit) {
                    $deposit->update(['status' => 'released', 'settle_reason' => 'Booking cancelled']);
                }
            });
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    /** A booking made a week before pickup through the real checkout, paid with the fake card. */
    private function book(string $name, string $class, string $pickup, string $return, string $pickupAt = 'office', string $returnAt = 'office', DriverStatus $driver = DriverStatus::Pending, bool $signedOnline = false): Reservation
    {
        $pickupUtc = CarbonImmutable::instance(LocalTime::toUtc($pickup));
        $this->clock(LocalTime::fromUtc($pickupUtc->subDays(7)->min(now()->subHours(2)))->format('Y-m-d H:i'));

        $trip = TripRequest::fromLocal(VehicleClass::where('slug', $class)->firstOrFail(), $pickup, $return,
            Place::location(Location::where('code', $pickupAt)->firstOrFail()), Place::location(Location::where('code', $returnAt)->firstOrFail()), []);
        $hold = app(HoldManager::class)->place($trip, 'demo-seed');
        $email = str($name)->replace('.', '')->slug('.').'@example.com';
        $draft = $this->driver($name, DriverStatus::Draft);
        $hold->update(['driver_id' => $draft->id]);

        $intent = app(Checkout::class)->start($hold->fresh(), new Renter($name, $email, '(555) 010-'.str_pad((string) random_int(100, 999), 4, '0', STR_PAD_LEFT)));
        if ($this->gateway instanceof StripePaymentGateway) {
            $this->gateway->payWithTestCard($intent->id);
        } elseif ($this->gateway instanceof FakePaymentGateway) {
            $this->gateway->pay($intent->id);
        }
        $reservation = app(PaymentRecorder::class)->succeeded($this->gateway->retrievePaymentIntent($intent->id));
        $draft->update(['status' => $driver]);

        if ($signedOnline) {
            $agreement = $reservation->agreements()->latest('id')->firstOrFail();
            app(AgreementSigning::class)->signOnline($agreement, $this->initials($name), $this->signature(), '127.0.0.1', 'Demo seed');
        }

        return $reservation->fresh();
    }

    /** Pickup at the counter: agreement signed if not yet, deposit hold, the 5-step inspection. */
    private function pickUp(Reservation $r, string $unit, int $miles, Fuel $fuel): void
    {
        $this->clock(LocalTime::fromUtc($r->pickup_at)->addMinutes(10)->format('Y-m-d H:i'));
        $agreement = $r->agreements()->latest('id')->firstOrFail();
        if (! $agreement->isSigned()) {
            app(AgreementSigning::class)->signAtCounter($agreement, $this->initials($r->customer->name), $this->signature(), $this->signature(), $this->staff);
        }
        app(Deposits::class)->place($r, $this->staff);

        $this->inspect($r, InspectionKind::Pickup, Vehicle::where('unit_number', $unit)->firstOrFail()->id, $miles, $fuel);
    }

    private function returnCar(Reservation $r, int $miles, Fuel $fuel, bool $damage = false): void
    {
        $this->clock(LocalTime::fromUtc($r->return_at)->subMinutes(20)->format('Y-m-d H:i'));
        $this->inspect($r->fresh(), InspectionKind::Return, (int) $r->fresh()->vehicle_id, $miles, $fuel, $damage);
    }

    private function inspect(Reservation $r, InspectionKind $kind, int $vehicleId, int $miles, Fuel $fuel, bool $damage = false): void
    {
        $inspections = app(Inspections::class);
        $inspection = $inspections->start($r, $kind, $this->staff);
        $inspections->saveCarAndMiles($inspection, $vehicleId, $miles, $fuel, UploadedFile::fake()->image('dashboard.jpg', 1200, 800));
        $inspections->saveQuickCheck($inspection, [], null);
        if ($damage) {
            $inspections->addDamage($inspection, 'front', 32, 58, 'scratch', 'Front bumper', 'New scratch, about 4 inches', 25000, [UploadedFile::fake()->image('scratch.jpg', 1200, 800)]);
        }
        $inspections->damageDone($inspection);
        $inspections->saveCondition($inspection, [], 'good');
        $inspections->finish($inspection->fresh(), $this->signature(), $this->staff);
    }

    private function extraDriver(Reservation $r, string $name, DriverStatus $status): void
    {
        $driver = $this->driver($name, $status);
        $driver->update(['customer_id' => $r->customer_id, 'submitted_at' => now()]);
        $r->drivers()->attach($driver->id, ['role' => 'additional']);
    }

    /** A fictional license with sample photos (stored encrypted as WebP like any upload). */
    private function driver(string $name, DriverStatus $status): Driver
    {
        $driver = Driver::create([
            'name' => $name,
            'email' => str($name)->replace('.', '')->slug('.').'@example.com',
            'phone' => '(555) 010-0'.random_int(100, 999),
            'dob' => '1988-0'.random_int(1, 9).'-1'.random_int(0, 9),
            'address' => random_int(100, 999).' Sample St, Springfield, IL 62701',
            'license_number' => 'S'.random_int(100, 999).'-'.random_int(100, 999).'-'.random_int(10, 99).'-'.random_int(100, 999).'-0',
            'license_state' => collect(['Florida, USA', 'Illinois, USA', 'Georgia, USA', 'Texas, USA'])->random(),
            'license_expires' => '2030-06-30',
            'status' => $status,
            'submitted_at' => now(),
        ]);
        $store = app(LicenseImageStore::class);
        $store->store($driver, 'license', UploadedFile::fake()->image('license.jpg', 1200, 760));
        $store->store($driver, 'insurance', UploadedFile::fake()->image('insurance.jpg', 1200, 760));

        return $driver;
    }

    private function clock(string $local): void
    {
        $utc = LocalTime::toUtc($local);
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }

    /** @return array<string, string> */
    private function initials(string $name): array
    {
        $i = collect(explode(' ', $name))->map(fn ($p) => mb_substr($p, 0, 1))->join('');

        return array_fill_keys(array_keys(AgreementSigning::KEY_TERMS), $i);
    }

    /** @return list<list<array{0: int, 1: int}>> a short scribble */
    private function signature(): array
    {
        return [[[10, 40], [30, 20], [50, 45], [70, 15], [95, 40], [120, 25], [140, 35]]];
    }
}
