<?php

namespace App\Domain\Drivers;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Input\LicenseNumber;
use App\Domain\Input\Names;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phone and walk-in bookings start without a driver (owner, Dec 10). The renter sends the license and
 * insurance card from Manage My Booking, or staff enter them at the counter. Either way the driver waits
 * for the usual check by hand in Driver approval. Photos become WebP; the originals are not kept.
 */
final class MainDriverIntake
{
    public const STATES = ['Alabama', 'Alaska', 'Arizona', 'Arkansas', 'California', 'Colorado', 'Connecticut', 'Delaware', 'District of Columbia', 'Florida', 'Georgia', 'Hawaii', 'Idaho', 'Illinois', 'Indiana', 'Iowa', 'Kansas', 'Kentucky', 'Louisiana', 'Maine', 'Maryland', 'Massachusetts', 'Michigan', 'Minnesota', 'Mississippi', 'Missouri', 'Montana', 'Nebraska', 'Nevada', 'New Hampshire', 'New Jersey', 'New Mexico', 'New York', 'North Carolina', 'North Dakota', 'Ohio', 'Oklahoma', 'Oregon', 'Pennsylvania', 'Rhode Island', 'South Carolina', 'South Dakota', 'Tennessee', 'Texas', 'Utah', 'Vermont', 'Virginia', 'Washington', 'West Virginia', 'Wisconsin', 'Wyoming'];

    public const EMPTY = ['name' => '', 'dob' => '', 'licenseName' => '', 'number' => '', 'state' => '', 'expires' => '', 'address' => '', 'city' => '', 'homeState' => '', 'zip' => '', 'insurer' => '', 'policy' => '', 'insured' => '', 'insuranceExpires' => ''];

    /** "Florida, USA" → "FL" for the one-line address. */
    public static function stateCode(string $option): string
    {
        $name = str_replace(', USA', '', $option);
        $codes = ['Alabama' => 'AL', 'Alaska' => 'AK', 'Arizona' => 'AZ', 'Arkansas' => 'AR', 'California' => 'CA', 'Colorado' => 'CO', 'Connecticut' => 'CT', 'Delaware' => 'DE', 'District of Columbia' => 'DC', 'Florida' => 'FL', 'Georgia' => 'GA', 'Hawaii' => 'HI', 'Idaho' => 'ID', 'Illinois' => 'IL', 'Indiana' => 'IN', 'Iowa' => 'IA', 'Kansas' => 'KS', 'Kentucky' => 'KY', 'Louisiana' => 'LA', 'Maine' => 'ME', 'Maryland' => 'MD', 'Massachusetts' => 'MA', 'Michigan' => 'MI', 'Minnesota' => 'MN', 'Mississippi' => 'MS', 'Missouri' => 'MO', 'Montana' => 'MT', 'Nebraska' => 'NE', 'Nevada' => 'NV', 'New Hampshire' => 'NH', 'New Jersey' => 'NJ', 'New Mexico' => 'NM', 'New York' => 'NY', 'North Carolina' => 'NC', 'North Dakota' => 'ND', 'Ohio' => 'OH', 'Oklahoma' => 'OK', 'Oregon' => 'OR', 'Pennsylvania' => 'PA', 'Rhode Island' => 'RI', 'South Carolina' => 'SC', 'South Dakota' => 'SD', 'Tennessee' => 'TN', 'Texas' => 'TX', 'Utah' => 'UT', 'Vermont' => 'VT', 'Virginia' => 'VA', 'Washington' => 'WA', 'West Virginia' => 'WV', 'Wisconsin' => 'WI', 'Wyoming' => 'WY'];

        return $codes[$name] ?? $option;
    }

    /** @return list<string> "Florida, USA" … plus Canada, Mexico, Another country */
    public static function stateOptions(): array
    {
        return array_merge(array_map(fn ($s) => $s.', USA', self::STATES), ['Canada', 'Mexico', 'Another country']);
    }

    public function needsLicense(Reservation $r): bool
    {
        return ! $r->drivers()->wherePivot('role', 'main')->exists();
    }

    /**
     * DriverChecks' names for this form: $d is the details array key ("driver" / "intake"); $photos the photo
     * properties for the license photo (front) and the insurance card (card).
     *
     * @param  array{front: string, card: string}  $photos
     * @return array<string, string>
     */
    public static function fields(string $d, array $photos): array
    {
        return [
            'name' => "$d.name", 'dob' => "$d.dob", 'address' => "$d.address", 'city' => "$d.city", 'homeState' => "$d.homeState", 'zip' => "$d.zip",
            'licenseName' => "$d.licenseName", 'number' => "$d.number", 'state' => "$d.state", 'expires' => "$d.expires",
            'insurer' => "$d.insurer", 'policy' => "$d.policy", 'insured' => "$d.insured", 'insuranceExpires' => "$d.insuranceExpires",
        ] + $photos;
    }

    /**
     * Rules for the form (fix/input-validation: the same checks as booking step 4).
     *
     * @param  array{front: string, card: string}  $photos
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    public function rules(Reservation $r, string $d, array $photos): array
    {
        return app(DriverChecks::class)->rules(self::fields($d, $photos), $r->pickup_at, $r->return_at);
    }

    /**
     * After the field rules: minimum age on the pickup day, and no photo used twice.
     *
     * @param  array{front: string, card: string}  $photos
     * @param  array<string, mixed>  $data  the component's values (dot notation)
     */
    public function after(Reservation $r, string $d, array $photos, array $data): \Closure
    {
        return app(DriverChecks::class)->after(self::fields($d, $photos), $data, $r->pickup_at);
    }

    /**
     * Tidies the typed details in place (names, license number, spaces) before they are checked.
     *
     * @param  array<string, string>  $details
     * @return array<string, string>
     */
    public static function clean(array $details): array
    {
        $details += array_intersect_key(self::EMPTY, ['name' => 1, 'licenseName' => 1]);
        foreach (['name', 'licenseName', 'insured'] as $k) {
            if (isset($details[$k])) {
                $details[$k] = Names::clean($details[$k]);
            }
        }
        // Left blank: the license (and the policy) are in the driver's own name.
        foreach (['licenseName', 'insured'] as $k) {
            if (array_key_exists($k, $details) && $details[$k] === '') {
                $details[$k] = $details['name'];
            }
        }
        if (isset($details['number'])) {
            $details['number'] = LicenseNumber::normalise($details['number']);
        }
        foreach (['address', 'city', 'zip', 'insurer', 'policy'] as $k) {
            if (isset($details[$k])) {
                $details[$k] = trim((string) preg_replace('/\s+/', ' ', $details[$k]));
            }
        }

        return $details;
    }

    /**
     * Warnings for the form and flags for staff: the license or policy in another name.
     *
     * @param  array<string, string>  $details
     * @return array<string, string>
     */
    public function warnings(Reservation $r, array $details): array
    {
        return app(DriverChecks::class)->warnings($details['name'] ?? null, $details['licenseName'] ?? null, $details['insured'] ?? null,
            array_filter([$r->customer?->name]));
    }

    /** @param array<string, string> $details validated */
    public function submit(Reservation $r, array $details, UploadedFile $license, UploadedFile $insurance, ?User $by): Driver
    {
        $details = self::clean($details + self::EMPTY);
        $details = self::clean($details);
        $flags = array_keys($this->warnings($r, $details)) ?: null;
        $driver = DB::transaction(function () use ($r, $details, $flags) {
            Reservation::query()->lockForUpdate()->findOrFail($r->id);
            if (! $this->needsLicense($r)) {
                throw ValidationException::withMessages(['intake' => 'This booking already has its main driver.']);
            }
            $driver = Driver::create([
                'customer_id' => $r->customer_id,
                'name' => $details['name'],
                'dob' => CarbonImmutable::parse($details['dob'])->toDateString(),
                'address' => $details['address'],
                'address_city' => $details['city'],
                'address_state' => $details['homeState'],
                'address_zip' => $details['zip'] !== '' ? strtoupper($details['zip']) : null,
                'license_name' => $details['licenseName'],
                'license_number' => $details['number'],
                'license_state' => $details['state'],
                'license_expires' => $details['expires'],
                'insurer' => $details['insurer'],
                'policy_number' => $details['policy'],
                'insured_name' => $details['insured'],
                'insurance_expires' => $details['insuranceExpires'],
                'review_flags' => $flags,
                'status' => DriverStatus::Pending,
                'submitted_at' => now(),
            ]);
            $r->drivers()->attach($driver, ['role' => 'main']);

            return $driver;
        });
        $store = app(LicenseImageStore::class);
        $store->store($driver, 'license', $license);
        $store->store($driver, 'insurance', $insurance);
        activity()->performedOn($r)->causedBy($by)->log('License and insurance card '.($by ? 'added at the counter' : 'sent online').' for '.$driver->name);
        app(BookingNotifier::class)->driverSubmitted($driver);

        return $driver;
    }
}
