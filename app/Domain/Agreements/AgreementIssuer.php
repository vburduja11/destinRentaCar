<?php

namespace App\Domain\Agreements;

use App\Domain\Settings\Policy;
use App\Models\Agreement;
use App\Models\AgreementTemplate;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues the agreement for a booking (RA- plus the booking's digits: DRC-10458 → RA-10458) with a frozen
 * copy of the current terms. A signed agreement is never edited: void and reissue makes the next version.
 */
final class AgreementIssuer
{
    public function __construct(private readonly Policy $policy, private readonly AgreementTerms $terms) {}

    public function issue(Reservation $reservation): Agreement
    {
        $template = AgreementTemplate::latestVersion() ?? throw new \RuntimeException('No rental terms. Run the settings seeder.');
        $number = $this->number($reservation);

        return DB::transaction(function () use ($reservation, $template, $number) {
            $version = (int) Agreement::query()->where('number', $number)->lockForUpdate()->max('version') + 1;

            return Agreement::create([
                'number' => $number,
                'version' => $version,
                'reservation_id' => $reservation->id,
                'agreement_template_id' => $template->id,
                'status' => AgreementStatus::Waiting,
                'terms_html' => $this->terms->html($template),
            ]);
        });
    }

    public function voidAndReissue(Agreement $agreement, string $reason, User $by): Agreement
    {
        if (! $by->can('agreements.void')) {
            throw new AuthorizationException('Only a manager or the owner can void an agreement.');
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['voidReason' => 'Write a short reason. It is kept with the voided copy.']);
        }
        if ($agreement->status === AgreementStatus::Voided) {
            throw ValidationException::withMessages(['voidReason' => 'This version is already voided.']);
        }

        return DB::transaction(function () use ($agreement, $reason, $by) {
            $agreement->update(['status' => AgreementStatus::Voided, 'voided_by' => $by->id, 'voided_at' => now(), 'void_reason' => trim($reason)]);
            activity()->performedOn($agreement)->causedBy($by)->log('Agreement voided');
            $next = $this->issue($agreement->reservation);
            activity()->performedOn($next)->causedBy($by)->log('Agreement reissued as version '.$next->version);

            return $next;
        });
    }

    /** The waiting or signed agreement of a booking (not a voided one). */
    public static function current(Reservation $reservation): ?Agreement
    {
        return Agreement::query()->where('reservation_id', $reservation->id)
            ->where('status', '!=', AgreementStatus::Voided)->orderByDesc('version')->first();
    }

    private function number(Reservation $reservation): string
    {
        $prefix = $this->policy->get('numbering.agreement_prefix');

        return (is_string($prefix) ? $prefix : 'RA-').preg_replace('/\D+/', '', $reservation->number);
    }
}
