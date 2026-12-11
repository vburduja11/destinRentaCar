<?php

namespace App\Domain\Drivers;

use App\Domain\Input\Emails;
use App\Domain\Input\LicenseNumber;
use App\Domain\Input\MailDomains;
use App\Domain\Input\Names;
use App\Domain\Input\Phone;
use App\Domain\Input\PostalCode;
use App\Domain\Settings\Policy;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * fix/input-validation: one set of rules for every form that takes a driver's details (booking step 4, Add a driver,
 * Send your license, Replace a photo, the counter). The browser runs the same checks first for instant messages
 * (resources/js/site/field-checks.js); these are the real gate.
 *
 * Fields are named logically and mapped to each form's own keys:
 *   name, email, phone, dob, address,
 *   licenseName, number, state, issued, expires,
 *   insurer, policy, insured, insuranceExpires,
 *   front, card  (license photo, insurance card photo)
 */
final class DriverChecks
{
    public const LICENSE_ENDS = 'Your license expires before your trip ends. Please use a valid license.';

    public const INSURANCE_ENDS = 'Your insurance must be active for the whole trip.';

    public const NAME_FORMAT = "Use letters, spaces and ' - . only.";

    public const PHONE_FORMAT = 'Enter a real phone number, like (850) 629-9209.';

    public function __construct(
        private readonly Policy $policy,
        private readonly MailDomains $domains,
        private readonly DocumentPhoto $photos,
    ) {}

    /** Last local day a license or policy may end on and still be refused: it must run past return + buffer. */
    public function validFrom(CarbonInterface $returnAt): CarbonImmutable
    {
        $buffer = $this->policy->get('drivers.document_buffer_days', 1);

        return LocalTime::fromUtc($returnAt)->startOfDay()->addDays(is_int($buffer) && $buffer >= 0 ? $buffer : 1)->toImmutable();
    }

    public function minimumAge(): int
    {
        $age = $this->policy->get('drivers.min_age', 21);

        return is_int($age) ? $age : 21;
    }

    public function youngDriverAge(): ?int
    {
        $age = $this->policy->get('drivers.young_driver_age', 25);

        return is_int($age) && $age > $this->minimumAge() ? $age : null;
    }

    /** @return array{0: int, 1: int} */
    public function licenseLength(): array
    {
        $min = $this->policy->get('drivers.license_number_min', 4);
        $max = $this->policy->get('drivers.license_number_max', 20);

        return [is_int($min) ? $min : 4, is_int($max) ? $max : 20];
    }

    /**
     * @param  array<string, string>  $keys  logical field => form key (only these are checked)
     * @param  array<string, bool>  $stored  photo field => already on file (then it may stay empty)
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    public function rules(array $keys, CarbonInterface $pickupAt, CarbonInterface $returnAt, array $stored = []): array
    {
        $validFrom = $this->validFrom($returnAt)->toDateString();
        $today = LocalTime::fromUtc(now())->toDateString();
        [$min, $max] = $this->licenseLength();
        $kb = $this->photos->maxMb() * 1024;

        $all = [
            'name' => ['required', 'string', 'max:120', $this->nameFormat()],
            'email' => ['required', 'string', 'max:160', 'email:rfc', $this->mailDomain()],
            'phone' => ['required', 'string', 'max:30', $this->phone()],
            'dob' => ['required', 'date', 'before:'.$today],
            'address' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:80', 'regex:/^[\pL][\pL .\'-]*$/u'],
            'homeState' => ['required', 'string', Rule::in(MainDriverIntake::stateOptions())],
            'zip' => ['nullable', 'string', 'max:12'],
            'licenseName' => ['nullable', 'string', 'max:120', $this->nameFormat()],
            'number' => ['required', 'string', 'max:40', function (string $a, mixed $v, Closure $fail) use ($min, $max) {
                if (! LicenseNumber::valid((string) $v, $min, $max)) {
                    $fail("Use {$min}–{$max} letters, numbers or dashes, as on the license.");
                }
            }],
            'state' => ['required', 'string', Rule::in(MainDriverIntake::stateOptions())],
            'issued' => ['nullable', 'date', 'before_or_equal:'.$today],
            'expires' => ['required', 'date', 'after_or_equal:'.$validFrom],
            'insurer' => ['required', 'string', 'max:120'],
            'policy' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/'],
            'insured' => ['nullable', 'string', 'max:120', $this->nameFormat()],
            'insuranceExpires' => ['required', 'date', 'after_or_equal:'.$validFrom],
            'front' => [($stored['front'] ?? false) ? 'nullable' : 'required', 'file', 'max:'.$kb, $this->photo()],
            'card' => [($stored['card'] ?? false) ? 'nullable' : 'required', 'file', 'max:'.$kb, $this->photo()],
        ];
        $messages = [
            'dob.before' => 'Enter the date of birth.',
            'issued.before_or_equal' => 'The issue date cannot be in the future.',
            'expires.after_or_equal' => self::LICENSE_ENDS,
            'insuranceExpires.after_or_equal' => self::INSURANCE_ENDS,
            'policy.regex' => 'Use the policy number as printed on the card.',
            'city.regex' => 'Use letters, spaces and \' - . only.',
            'state.in' => 'Choose the state or country from the list.',
            'email.email' => 'Enter an email like name@example.com.',
            'front.required' => 'Add a photo of the driver’s license.',
            'card.required' => 'Add a photo of the insurance card.',
            'front.max' => 'That file is over '.$this->photos->maxMb().' MB. Try a smaller one.',
            'card.max' => 'That file is over '.$this->photos->maxMb().' MB. Try a smaller one.',
        ];
        $names = [
            'name' => 'legal name', 'email' => 'email', 'phone' => 'phone', 'dob' => 'date of birth', 'address' => 'street address', 'city' => 'city', 'homeState' => 'state or country', 'zip' => 'ZIP code',
            'licenseName' => 'name on the license', 'number' => 'license number', 'state' => 'state or country', 'issued' => 'issue date',
            'expires' => 'expiry date', 'insurer' => 'insurance company', 'policy' => 'policy number', 'insured' => 'name on the policy',
            'insuranceExpires' => 'policy end date',
        ];

        $rules = $outMessages = $outNames = [];
        foreach ($keys as $field => $key) {
            $rules[$key] = $all[$field];
            if (isset($names[$field])) {
                $outNames[$key] = $names[$field];
            }
        }
        foreach ($messages as $k => $text) {
            [$field, $rule] = explode('.', $k, 2);
            if (isset($keys[$field])) {
                $outMessages[$keys[$field].'.'.$rule] = $text;
            }
        }

        return [$rules, $outMessages, $outNames];
    }

    /**
     * After the field rules: the minimum age on the pickup day, and the same photo not used for license and card.
     *
     * @param  array<string, string>  $keys
     * @param  array<string, mixed>  $data  the form's values, by form key (dot notation)
     * @param  array<string, string|null>  $storedHashes  photo field => hash of the photo already on file
     */
    public function after(array $keys, array $data, CarbonInterface $pickupAt, string $who = 'Main driver', array $storedHashes = []): Closure
    {
        return function (Validator $v) use ($keys, $data, $pickupAt, $who, $storedHashes) {
            $v->after(function (Validator $v) use ($keys, $data, $pickupAt, $who, $storedHashes) {
                $dobKey = $keys['dob'] ?? null;
                if ($dobKey !== null && ! $v->errors()->has($dobKey) && filled(data_get($data, $dobKey))) {
                    $age = MinimumAge::ageOn(CarbonImmutable::parse((string) data_get($data, $dobKey)), $pickupAt);
                    if ($age < $this->minimumAge()) {
                        $v->errors()->add($dobKey, "{$who} must be {$this->minimumAge()} or older");
                    }
                }

                // US home address: a 5-digit ZIP or ZIP+4; other countries may leave it blank.
                $zipKey = $keys['zip'] ?? null;
                $stateKey = $keys['homeState'] ?? null;
                if ($zipKey !== null && $stateKey !== null && ! $v->errors()->has($zipKey)) {
                    $zip = trim((string) data_get($data, $zipKey));
                    $us = str_ends_with((string) data_get($data, $stateKey), ', USA');
                    if (($us || $zip !== '') && ! PostalCode::valid($zip) && ($us || preg_match('/^[A-Za-z0-9 -]{3,12}$/', $zip) !== 1)) {
                        $v->errors()->add($zipKey, 'Enter the 5-digit ZIP code (or ZIP+4).');
                    }
                }

                // No picture used twice: the insurance card must not be the license photo again.
                $order = ['front', 'card'];
                $labels = ['front' => 'the driver’s license', 'card' => 'the insurance card'];
                $hashes = array_filter($storedHashes);
                $new = [];
                foreach ($order as $field) {
                    $file = isset($keys[$field]) ? data_get($data, $keys[$field]) : null;
                    if ($file instanceof UploadedFile && ($hash = DocumentPhoto::hash((string) $file->getRealPath())) !== null) {
                        $hashes[$field] = $hash;
                        $new[$field] = true;
                    }
                }
                foreach ($order as $i => $field) {
                    if (! isset($new[$field]) || $v->errors()->has($keys[$field])) {
                        continue;
                    }
                    foreach ($hashes as $other => $hash) {
                        $before = ! isset($new[$other]) || array_search($other, $order, true) < $i;
                        if ($other !== $field && $before && $hash === $hashes[$field]) {
                            $v->errors()->add($keys[$field], 'This is the same picture as '.$labels[$other].'. Please upload '.$labels[$field].'.');
                            break;
                        }
                    }
                }
            });
        };
    }

    /**
     * Warnings that never block (staff review instead): the name on the license or the policy differs from the driver.
     *
     * @param  list<string>  $people  everyone on the booking the policy may belong to (renter and drivers)
     * @return array<string, string> flag => message shown next to the field
     */
    public function warnings(?string $driverName, ?string $licenseName, ?string $insured = null, array $people = []): array
    {
        $out = [];
        if (filled($driverName) && filled($licenseName) && ! Names::matches($driverName, $licenseName)) {
            $out['license_name'] = 'The name on the license does not match '.Names::clean($driverName).'. You can continue; our team will check it.';
        }
        $people = array_values(array_filter([$driverName, ...$people]));
        if (filled($insured) && $people !== [] && ! collect($people)->contains(fn ($p) => Names::matches($p, $insured))) {
            $out['insured_name'] = 'The name on the policy does not match a driver on this booking. You can continue; our team will check it.';
        }

        return $out;
    }

    private function nameFormat(): Closure
    {
        return function (string $a, mixed $v, Closure $fail) {
            if (filled($v) && ! Names::valid((string) $v)) {
                $fail(self::NAME_FORMAT);
            }
        };
    }

    /** US numbers as typed; other countries start with + and the country code. */
    private function phone(): Closure
    {
        return function (string $a, mixed $v, Closure $fail) {
            if (! Phone::valid((string) $v)) {
                $fail(self::PHONE_FORMAT);
            }
        };
    }

    private function mailDomain(): Closure
    {
        return function (string $a, mixed $v, Closure $fail) {
            $email = Emails::normalise((string) $v);
            $domain = substr((string) strrchr($email, '@'), 1);
            if ($domain !== '' && ! $this->domains->accepts($domain)) {
                $suggestion = Emails::suggest($email);
                $fail($suggestion !== null ? "We can't find that email domain. Did you mean {$suggestion}?" : "We can't find that email domain. Check the spelling.");
            }
        };
    }

    private function photo(): Closure
    {
        return function (string $a, mixed $file, Closure $fail) {
            $problem = $file instanceof UploadedFile ? $this->photos->problem((string) $file->getRealPath()) : 'That file did not upload. Please try again.';
            if ($problem !== null) {
                $fail($problem);
            }
        };
    }
}
