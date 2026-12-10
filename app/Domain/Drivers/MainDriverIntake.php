<?php

namespace App\Domain\Drivers;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Fleet\WebpImageStore;
use App\Domain\Settings\Policy;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Phone and walk-in bookings start without a driver (owner, Dec 10). The renter sends the license and
 * insurance card from Manage My Booking, or staff enter them at the counter. Either way the driver waits
 * for the usual check by hand in Driver approval. Photos become WebP; the originals are not kept.
 */
final class MainDriverIntake
{
    public const STATES = ['Alabama', 'Alaska', 'Arizona', 'Arkansas', 'California', 'Colorado', 'Connecticut', 'Delaware', 'District of Columbia', 'Florida', 'Georgia', 'Hawaii', 'Idaho', 'Illinois', 'Indiana', 'Iowa', 'Kansas', 'Kentucky', 'Louisiana', 'Maine', 'Maryland', 'Massachusetts', 'Michigan', 'Minnesota', 'Mississippi', 'Missouri', 'Montana', 'Nebraska', 'Nevada', 'New Hampshire', 'New Jersey', 'New Mexico', 'New York', 'North Carolina', 'North Dakota', 'Ohio', 'Oklahoma', 'Oregon', 'Pennsylvania', 'Rhode Island', 'South Carolina', 'South Dakota', 'Tennessee', 'Texas', 'Utah', 'Vermont', 'Virginia', 'Washington', 'West Virginia', 'Wisconsin', 'Wyoming'];

    public const EMPTY = ['name' => '', 'dob' => '', 'number' => '', 'state' => '', 'expires' => '', 'address' => '', 'insurer' => '', 'policy' => '', 'insuranceExpires' => ''];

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
     * Rules for the form; $d is the details array key ("driver" / "intake"), $license/$insurance the photo properties.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    public function rules(Reservation $r, string $d, string $license, string $insurance): array
    {
        $isPhoto = function (string $attribute, mixed $file, \Closure $fail): void {
            $path = $file instanceof UploadedFile ? (string) $file->getRealPath() : '';
            if (! WebpImageStore::isAcceptedImage($path)) {
                $fail(WebpImageStore::MESSAGE);
            }
        };
        $insuranceRequired = app(Policy::class)->get('drivers.insurance_card_required') !== false;
        $returnDay = CarbonImmutable::instance($r->return_at)->toDateString();

        return [[
            "$d.name" => ['required', 'string', 'max:120'],
            "$d.dob" => ['required', 'date', 'before:today'],
            "$d.number" => ['required', 'string', 'max:30'],
            "$d.state" => ['required', 'string', 'max:60'],
            "$d.expires" => ['required', 'date', 'after:'.$returnDay],
            "$d.address" => ['required', 'string', 'max:255'],
            "$d.insurer" => [$insuranceRequired ? 'required' : 'nullable', 'string', 'max:120'],
            "$d.policy" => [$insuranceRequired ? 'required' : 'nullable', 'string', 'max:60'],
            "$d.insuranceExpires" => ['nullable', 'date'],
            $license => ['required', 'file', 'max:15360', $isPhoto],
            $insurance => [$insuranceRequired ? 'required' : 'nullable', 'file', 'max:15360', $isPhoto],
        ], [
            "$license.required" => 'Add a photo of the driver’s license.',
            "$insurance.required" => 'Add a photo of the insurance card.',
            "$d.dob.before" => 'Enter the date of birth.',
            "$d.expires.after" => 'The license must be valid until after the return.',
        ], [
            "$d.name" => 'legal name', "$d.dob" => 'date of birth', "$d.number" => 'license number', "$d.state" => 'state or country',
            "$d.expires" => 'expiry date', "$d.address" => 'home address', "$d.insurer" => 'insurance company', "$d.policy" => 'policy number',
            "$d.insuranceExpires" => 'insurance end date',
        ]];
    }

    /**
     * Adds the minimum-age check (rule 1) after the field rules.
     *
     * @param  array<string, string>  $details
     */
    public function ageCheck(Reservation $r, string $d, array $details): \Closure
    {
        return function (Validator $v) use ($r, $d, $details) {
            $v->after(function (Validator $v) use ($r, $d, $details) {
                if (! $v->errors()->has("$d.dob") && ($message = app(MinimumAge::class)->check(CarbonImmutable::parse($details['dob']), $r->pickup_at)) !== null) {
                    $v->errors()->add("$d.dob", $message);
                }
            });
        };
    }

    /** @param array<string, string> $details validated */
    public function submit(Reservation $r, array $details, UploadedFile $license, ?UploadedFile $insurance, ?User $by): Driver
    {
        $driver = DB::transaction(function () use ($r, $details) {
            Reservation::query()->lockForUpdate()->findOrFail($r->id);
            if (! $this->needsLicense($r)) {
                throw ValidationException::withMessages(['intake' => 'This booking already has its main driver.']);
            }
            $driver = Driver::create([
                'customer_id' => $r->customer_id,
                'name' => trim($details['name']),
                'dob' => CarbonImmutable::parse($details['dob'])->toDateString(),
                'address' => trim($details['address']),
                'license_number' => trim($details['number']),
                'license_state' => $details['state'],
                'license_expires' => $details['expires'],
                'insurer' => trim((string) ($details['insurer'] ?? '')) ?: null,
                'policy_number' => trim((string) ($details['policy'] ?? '')) ?: null,
                'insurance_expires' => ($details['insuranceExpires'] ?? '') ?: null,
                'status' => DriverStatus::Pending,
                'submitted_at' => now(),
            ]);
            $r->drivers()->attach($driver, ['role' => 'main']);

            return $driver;
        });
        $store = app(LicenseImageStore::class);
        $store->store($driver, 'license', $license);
        if ($insurance !== null) {
            $store->store($driver, 'insurance', $insurance);
        }
        activity()->performedOn($r)->causedBy($by)->log('License and insurance card '.($by ? 'added at the counter' : 'sent online').' for '.$driver->name);
        app(BookingNotifier::class)->driverSubmitted($driver);

        return $driver;
    }
}
