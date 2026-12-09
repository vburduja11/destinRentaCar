<?php

namespace App\Domain\Agreements;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Models\AgreementTemplate;
use Illuminate\Support\Str;

/**
 * Turns a terms version into HTML with today's rule values filled in. A value that is not set yet is
 * described in words ("the minimum age in our rental rules"), never guessed.
 */
final class AgreementTerms
{
    /** Required word for word in at least 10-point type when the renter's insurance is primary (§ 627.7263, Florida Statutes). */
    public const FLORIDA_NOTICE = 'The valid and collectible liability insurance and personal injury protection insurance of any authorized rental or leasing driver is primary for the limits of liability and personal injury protection coverage required by ss. 324.021(7) and 627.736, Florida Statutes.';

    public function __construct(private readonly Policy $policy, private readonly BusinessIdentity $business) {}

    public function html(AgreementTemplate $template): string
    {
        $body = strtr($template->body, array_map(fn (string $v) => str_replace(['*', '_', '[', ']'], ['\*', '\_', '\[', '\]'], e($v)), $this->values()));

        return Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /** @return array<string, string> */
    public function values(): array
    {
        $age = $this->policy->get('drivers.min_age');
        $days = $this->policy->get('trip.max_days');

        return [
            '{min_age}' => is_int($age) ? $age.' years old' : 'the minimum age in our rental rules',
            '{max_days}' => is_int($days) ? $days.' '.Str::plural('day', $days) : 'the longest rental in our rental rules',
            '{business_name}' => $this->business->name(),
            '{business_phone}' => $this->business->phone() ?? 'the phone number on our website',
        ];
    }

    public static function hasFloridaNotice(string $body): bool
    {
        return str_contains(preg_replace('/\s+/', ' ', str_replace(['**', '> '], '', $body)) ?? '', self::FLORIDA_NOTICE);
    }
}
