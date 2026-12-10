<?php

namespace App\Domain\Manage;

use App\Mail\ManageBookingCode;
use App\Mail\ManageBookingLink;
use App\Models\Reservation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * No customer accounts (spec §4.3): booking number + email → a signed link (30 minutes) or a
 * 6-digit code by email. Opening either grants this browser the booking for a few hours.
 * Tries are limited: 5 per 15 minutes per browser address, and 5 wrong codes.
 */
final class ManageAccess
{
    public const LINK_MINUTES = 30;

    public const CODE_MINUTES = 15;

    public const SESSION_HOURS = 3;

    public const MAX_TRIES = 5;

    public static function normalise(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        return $digits === '' ? strtoupper(trim($number)) : 'DRC-'.$digits;
    }

    public function tooManyTries(string $ip): bool
    {
        return RateLimiter::tooManyAttempts('manage-find:'.$ip, self::MAX_TRIES);
    }

    /** Counts a try; null when the number does not exist or the email does not match. */
    public function find(string $number, string $email, string $ip): ?Reservation
    {
        RateLimiter::hit('manage-find:'.$ip, self::CODE_MINUTES * 60);
        $reservation = Reservation::query()->with('customer')->firstWhere('number', self::normalise($number));

        return $reservation !== null && mb_strtolower(trim($email)) === mb_strtolower((string) $reservation->customer?->email) ? $reservation : null;
    }

    public function exists(string $number): bool
    {
        return Reservation::query()->where('number', self::normalise($number))->exists();
    }

    public function sendLink(Reservation $reservation): void
    {
        Mail::to((string) $reservation->customer?->email)->send(new ManageBookingLink($reservation, $this->link($reservation, self::LINK_MINUTES)));
    }

    /** A signed link that opens the booking (also used for "Send pay link", with a page to go to). */
    public function link(Reservation $reservation, int $minutes, string $to = 'dashboard'): string
    {
        // Signed without the host, so the link survives proxies and the site's own address changes.
        return url(URL::temporarySignedRoute('manage.open', now()->addMinutes($minutes), ['number' => $reservation->number, 'to' => $to], absolute: false));
    }

    public function sendCode(Reservation $reservation): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->codeKey($reservation), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::CODE_MINUTES));
        Mail::to((string) $reservation->customer?->email)->send(new ManageBookingCode($reservation, $code));
    }

    /** True once, for the right code; five wrong codes end it. */
    public function checkCode(Reservation $reservation, string $code): bool
    {
        $key = $this->codeKey($reservation);
        $saved = Cache::get($key);
        if (! is_array($saved)) {
            return false;
        }
        if (Hash::check(preg_replace('/\D+/', '', $code) ?? '', (string) $saved['hash'])) {
            Cache::forget($key);

            return true;
        }
        $saved['tries'] = (int) $saved['tries'] + 1;
        $saved['tries'] >= self::MAX_TRIES ? Cache::forget($key) : Cache::put($key, $saved, now()->addMinutes(self::CODE_MINUTES));

        return false;
    }

    public function grant(Reservation $reservation): void
    {
        session()->put('manage.'.$reservation->number, now()->addHours(self::SESSION_HOURS)->getTimestamp());
    }

    public function granted(string $number): bool
    {
        $until = session()->get('manage.'.$number);

        return is_int($until) && $until > now()->getTimestamp();
    }

    /** "j•••@example.com" */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }

    private function codeKey(Reservation $reservation): string
    {
        return 'manage-code:'.$reservation->number;
    }
}
