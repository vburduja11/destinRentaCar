<?php

namespace App\Http\Controllers\Site;

use App\Domain\Agreements\AgreementTerms;
use App\Domain\Settings\Policy;
use App\Http\Controllers\Controller;
use App\Models\AgreementTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * /legal/{terms|cancellation|privacy}. Terms: the owner's paper form, word for word (resources/legal/terms.md),
 * with the rule values filled in; the rental agreement's own versions are not touched. Cancellation: built from rules 7, 10 and 24. Privacy: what the system really keeps, from Settings.
 * A value that isn't set is left out, never guessed.
 */
class LegalPagesController extends Controller
{
    public function __construct(private readonly Policy $policy) {}

    public function show(string $page, AgreementTerms $terms): View
    {
        $file = resource_path('legal/terms.md');

        return view('site.legal', [
            'page' => $page,
            'termsHtml' => $page === 'terms' ? $terms->html(new AgreementTemplate(['body' => (string) file_get_contents($file)])) : null,
            'updated' => $page === 'terms' ? Carbon::createFromTimestamp((int) filemtime($file)) : null,
            'cancel' => $page === 'cancellation' ? $this->cancellation() : [],
            'retentionDays' => $this->int('drivers.license_retention_days'),
        ]);
    }

    /** @return array{free_hours: ?int, late_pct: ?int, no_show_pct: ?int, rejected: ?string, release_hours: ?int, instant: bool} */
    private function cancellation(): array
    {
        $bps = fn (string $key) => ($v = $this->int($key)) === null ? null : (int) round($v / 100);

        return [
            'free_hours' => $this->int('booking.free_cancellation_hours'),
            'late_pct' => $bps('booking.late_cancellation_refund_bps'),
            'no_show_pct' => $bps('booking.no_show_refund_bps'),
            'rejected' => is_string($r = $this->policy->get('money.driver_rejected_refund')) ? $r : null,
            'release_hours' => $this->int('money.deposit_release_hours'),
            'instant' => $this->policy->get('booking.instant_changes') === true,
        ];
    }

    private function int(string $key): ?int
    {
        $v = $this->policy->get($key);

        return is_int($v) ? $v : null;
    }
}
