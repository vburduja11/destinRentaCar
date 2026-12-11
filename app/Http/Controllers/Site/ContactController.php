<?php

namespace App\Http\Controllers\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Site\Seo\SiteFacts;
use App\Domain\Site\SiteCatalog;
use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Contracts\View\View;

/** /contact (SEO phase 2, local SEO): name, address and phone exactly as everywhere else, hours, and a map. */
class ContactController extends Controller
{
    public function __invoke(BusinessIdentity $business, SiteFacts $facts, SiteCatalog $catalog): View
    {
        $office = $catalog->office();
        $query = $office instanceof Location && $office->latitude !== null && $office->longitude !== null
            ? $office->latitude.','.$office->longitude
            : $business->name().', '.$business->addressOneLine();

        return view('site.contact', [
            'business' => $business,
            'hours' => $facts->hoursTable(),
            'mapEmbed' => 'https://www.google.com/maps?q='.rawurlencode($query).'&output=embed',
            'mapLink' => $facts->text('seo.gbp_url') ?? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query),
        ]);
    }
}
