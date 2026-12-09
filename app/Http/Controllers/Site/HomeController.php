<?php

namespace App\Http\Controllers\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\SiteCatalog;
use App\Http\Controllers\Controller;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/** Homepage, Figma "Website — Homepage" (desktop 274:1357, mobile 287:526). */
class HomeController extends Controller
{
    public function __invoke(SiteCatalog $catalog, FaqCatalog $faqs, BusinessIdentity $business): View
    {
        $classes = $catalog->classes();

        return view('site.home', [
            'classes' => $classes,
            'heroClass' => $classes->firstWhere('slug', 'ford-mustang'),
            'categories' => $catalog->categories(),
            'locations' => $catalog->locations(),
            'office' => $catalog->office(),
            'places' => $catalog->placeOptions(),
            'faqs' => $faqs->all(),
            'business' => $business,
            'search' => self::defaultSearch(),
            'benefits' => [
                ['receipt', 'Prices you see before you pay', 'Rental, extras, delivery, fees and tax, line by line.'],
                ['delivery', 'Delivery to where you stay', 'VPS, ECP and DTS airports, or a spot you choose.'],
                ['map-pin', 'A local team', 'Locally owned in Miramar Beach for over 10 years.'],
                ['calendar', 'Manage it online', 'Change dates, add a driver or extras any time.'],
            ],
        ]);
    }

    /**
     * Tomorrow 10 AM to three days later, Miramar Beach time (Figma shows Fri 10 AM → Mon 10 AM).
     *
     * @return array{pickup: CarbonImmutable, return: CarbonImmutable}
     */
    public static function defaultSearch(): array
    {
        $pickup = CarbonImmutable::now(LocalTime::zone())->addDay()->setTime(10, 0);

        return ['pickup' => $pickup, 'return' => $pickup->addDays(3)];
    }
}
