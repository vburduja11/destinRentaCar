<?php

namespace App\Domain\Agreements;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Models\Agreement;
use App\Models\Reservation;
use App\Models\User;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Who signs where (rule 25) and the act of signing. Airport bookings always sign online: nobody meets the
 * renter (decided Dec 9). Each key term gets the renter's initials; the signature is drawn by finger or mouse.
 */
final class AgreementSigning
{
    /** The four key points renters initial (Notion hub; Figma A08), with the rule that sets each one. */
    public const KEY_TERMS = [
        'fuel' => ['Fuel and refuel charge', 'trip.fuel_rule'],
        'damage' => ['Damage and cleaning', 'trip.damage_wording'],
        'prohibited' => ['Prohibited uses', 'trip.prohibited_uses'],   // the list comes from rule 13: termLabel()
        'insurance' => ['Your own insurance is primary', 'insurance.wording'],
    ];

    public const AIRPORTS = ['vps', 'ecp', 'dts'];

    /** Shortest total stroke length that counts as a signature, in pad units (the pad is 600 × 200). */
    public const MIN_LENGTH = 40;

    public function __construct(private readonly Policy $policy) {}

    public function isAirport(Reservation $reservation): bool
    {
        return in_array($reservation->pickupLocation?->code, self::AIRPORTS, true);
    }

    /** Does the booking flow ask this renter to sign online? Not set yet means at pickup, except airports. */
    public function signsOnline(Reservation $reservation): bool
    {
        return $this->isAirport($reservation) || in_array($this->policy->get('booking.signing'), ['online', 'both'], true);
    }

    /** May the renter leave signing for the counter? Only with "Either", and never at an airport. */
    public function mayWaitForPickup(Reservation $reservation): bool
    {
        return ! $this->isAirport($reservation) && $this->policy->get('booking.signing') === 'both';
    }

    /**
     * @param  array<string, string>  $initials
     * @param  list<list<array{0: float|int, 1: float|int}>>  $signature
     */
    public function signOnline(Agreement $agreement, array $initials, array $signature, ?string $ip, ?string $agent): void
    {
        $this->guardWaiting($agreement);
        $now = now();
        $agreement->fill([
            'status' => AgreementStatus::Signed,
            'initials' => $this->only($initials),
            'renter_signature' => $signature,
            'renter_signed_at' => $now,
            'esign_consent_at' => $now,
            'signed_via' => 'online',
            'signer_ip' => $ip,
            'signer_agent' => $agent === null ? null : mb_substr($agent, 0, 255),
        ]);
        $agreement->content_hash = self::hash($agreement);
        $agreement->save();
        activity()->performedOn($agreement)->log('Agreement signed online');
        if ($agreement->reservation !== null) {
            app(BookingNotifier::class)->gatesChanged($agreement->reservation);
        }
    }

    /**
     * @param  array<string, string>  $initials
     * @param  list<list<array{0: float|int, 1: float|int}>>  $renter
     * @param  list<list<array{0: float|int, 1: float|int}>>  $clerkSignature
     */
    public function signAtCounter(Agreement $agreement, array $initials, array $renter, array $clerkSignature, User $clerk): void
    {
        $this->guardWaiting($agreement);
        $now = now();
        $agreement->fill([
            'status' => AgreementStatus::Signed,
            'initials' => $this->only($initials),
            'renter_signature' => $renter,
            'renter_signed_at' => $now,
            'clerk_id' => $clerk->id,
            'clerk_signature' => $clerkSignature,
            'clerk_signed_at' => $now,
            'signed_via' => 'counter',
        ]);
        $agreement->content_hash = self::hash($agreement);
        $agreement->save();
        activity()->performedOn($agreement)->causedBy($clerk)->log('Agreement signed at the counter');
    }

    /** SHA-256 over what was signed, so any later change to the stored copy shows. */
    public static function hash(Agreement $agreement): string
    {
        return hash('sha256', (string) json_encode([
            $agreement->number, $agreement->version, $agreement->terms_html, $agreement->initials,
            $agreement->renter_signature, $agreement->renter_signed_at?->toIso8601String(),
            $agreement->clerk_signature, $agreement->clerk_signed_at?->toIso8601String(),
        ]));
    }

    /** Validation rule for a drawn signature: strokes of [x, y] points, long enough to be more than a dot. */
    public static function signatureRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $length = 0.0;
            $points = 0;
            foreach (is_array($value) ? $value : [] as $stroke) {
                if (! is_array($stroke)) {
                    $fail('Sign in the box.');

                    return;
                }
                $last = null;
                foreach ($stroke as $p) {
                    if (! is_array($p) || count($p) !== 2 || ! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null)
                        || $p[0] < 0 || $p[0] > 600 || $p[1] < 0 || $p[1] > 200 || ++$points > 5000) {
                        $fail('Sign in the box.');

                        return;
                    }
                    if ($last !== null) {
                        $length += hypot((float) $p[0] - $last[0], (float) $p[1] - $last[1]);
                    }
                    $last = [(float) $p[0], (float) $p[1]];
                }
            }
            if ($length < self::MIN_LENGTH) {
                $fail('Sign in the box with your finger or mouse.');
            }
        };
    }

    /** The text renters initial; "Prohibited uses: smoking, pets, …" lists what rule 13 sets. */
    public static function termLabel(string $key): string
    {
        $label = self::KEY_TERMS[$key][0];
        if ($key !== 'prohibited') {
            return $label;
        }
        $field = PolicyCatalog::field('trip.prohibited_uses');
        $chosen = app(Policy::class)->get('trip.prohibited_uses');
        $names = collect(is_array($chosen) ? $chosen : [])
            ->map(fn ($k) => $field->options[(string) $k] ?? null)->filter()
            ->map(fn (string $n) => lcfirst($n))->values();

        return $names->isEmpty() ? $label : $label.': '.$names->join(', ');
    }

    /** @return array<string, array<int, mixed>> */
    public static function initialsRules(string $prefix = 'initials'): array
    {
        $rules = [];
        foreach (array_keys(self::KEY_TERMS) as $key) {
            $rules[$prefix.'.'.$key] = ['required', 'string', 'max:4', 'regex:/^[\pL]{1,4}$/u'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function initialsMessages(string $prefix = 'initials'): array
    {
        $messages = [];
        foreach (array_keys(self::KEY_TERMS) as $key) {
            $messages[$prefix.'.'.$key.'.required'] = 'Initial “'.self::termLabel($key).'”.';
            $messages[$prefix.'.'.$key.'.regex'] = 'Use letters only, up to 4.';
        }

        return $messages;
    }

    /** "Jordan A. Reyes" → "JAR". */
    public static function initialsFor(?string $name): string
    {
        $letters = collect(preg_split('/[\s\-]+/u', trim((string) $name)) ?: [])
            ->map(fn (string $part) => mb_strtoupper(mb_substr(preg_replace('/[^\pL]/u', '', $part) ?? '', 0, 1)))
            ->filter()->take(4)->implode('');

        return $letters;
    }

    private function guardWaiting(Agreement $agreement): void
    {
        $agreement->refresh();
        if ($agreement->status !== AgreementStatus::Waiting) {
            throw ValidationException::withMessages(['signature' => 'This agreement is already '.strtolower($agreement->status->label()).'.']);
        }
    }

    /**
     * @param  array<string, string>  $initials
     * @return array<string, string>
     */
    private function only(array $initials): array
    {
        return collect(self::KEY_TERMS)->map(fn ($_, string $key) => mb_strtoupper((string) ($initials[$key] ?? '')))->all();
    }
}
