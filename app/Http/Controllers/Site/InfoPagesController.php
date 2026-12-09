<?php

namespace App\Http\Controllers\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\SiteCatalog;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Support\Money;
use Illuminate\Contracts\View\View;

/** Figma "Website — Info pages (Delivery, How it works, FAQ)", page 3:3. */
class InfoPagesController extends Controller
{
    public function __construct(private BusinessIdentity $business, private Policy $policy) {}

    public function delivery(SiteCatalog $catalog, FaqCatalog $faqs): View
    {
        $locations = $catalog->locations()->keyBy('code');

        $places = array_map(function (array $place) use ($locations) {
            $location = $locations->get($place['code']);

            return $place + ['fee' => $location instanceof Location ? self::feeText($location->deliveryFeeCents()) : 'Shown at booking'];
        }, $catalog->placeOptions());

        $notice = $this->policy->get('delivery.notice_hours');

        return view('site.info.delivery', [
            'business' => $this->business,
            'places' => $places,
            'codes' => array_column($places, 'code'),
            'notice' => is_int($notice) ? $notice : null,
            'insuranceCard' => (bool) $this->policy->get('drivers.insurance_card_required'),
            'faqs' => $faqs->grouped()['Pickup & return'],
        ]);
    }

    public function howItWorks(): View
    {
        $places = (array) ($this->policy->get('delivery.places') ?? []);

        return view('site.info.how-it-works', [
            'business' => $this->business,
            'airports' => array_intersect(['vps', 'ecp', 'dts'], $places) !== [],
            'prefix' => (string) ($this->policy->get('numbering.booking_prefix') ?? 'DRC-'),
            'insuranceCard' => (bool) $this->policy->get('drivers.insurance_card_required'),
            'depositWhen' => match ($this->policy->get('money.deposit_timing')) {
                'at_booking' => 'when you book',
                'before_pickup' => 'shortly before pickup',
                default => 'at pickup',
            },
        ]);
    }

    /** Holding page until Phase 11; tells airport renters where their "Good to go" details will appear. */
    public function myBooking(): View
    {
        $places = (array) ($this->policy->get('delivery.places') ?? []);

        return view('site.my-booking', [
            'airports' => array_intersect(['vps', 'ecp', 'dts'], $places) !== [],
        ]);
    }

    public function faq(FaqCatalog $faqs): View
    {
        return view('site.info.faq', [
            'business' => $this->business,
            'groups' => $faqs->grouped(),
        ]);
    }

    private static function feeText(?int $cents): string
    {
        return match (true) {
            $cents === 0 => 'Free',
            is_int($cents) => Money::format($cents).' each way',
            // Airports and custom spots: one fee to deliver, one to collect (rule 15).
            default => 'Shown at booking',
        };
    }
}
