<?php

namespace App\Http\Controllers\Site;

use App\Domain\Site\FaqCatalog;
use App\Domain\Site\HowItWorks;
use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SiteFacts;
use App\Domain\Site\SiteCatalog;
use App\Http\Controllers\Controller;
use App\Models\VehicleClass;
use Illuminate\Contracts\View\View;

/** /cars/… and /locations/… (SEO part 3). Copy is built from the fleet and the settings by SiteFacts. */
class LandingPagesController extends Controller
{
    public function __construct(
        private readonly LandingPages $pages,
        private readonly SiteFacts $facts,
        private readonly PublicPages $public,
        private readonly SiteCatalog $catalog,
    ) {}

    public function cars(): View
    {
        return view('site.landing.cars', $this->shared() + [
            'types' => collect($this->pages->carSlugs())->map(fn (string $slug) => [
                'slug' => $slug,
                'label' => LandingPages::CARS[$slug]['label'],
                'classes' => $this->pages->classesFor($slug),
                'from' => $this->facts->fromPriceInStock($this->pages->classesFor($slug)),
            ]),
        ]);
    }

    public function car(string $slug, FaqCatalog $faqs, HowItWorks $how): View
    {
        $classes = $this->pages->classesFor($slug);
        abort_if(! isset(LandingPages::CARS[$slug]) || $classes->isEmpty(), 404);

        return view('site.landing.car', $this->shared() + [
            'slug' => $slug,
            'page' => LandingPages::CARS[$slug],
            'classes' => $classes,
            'from' => $this->facts->fromPriceInStock($classes),
            'kinds' => $classes->map(fn (VehicleClass $c) => $c->category->value)->unique()->values()->all(),
            'steps' => $how->steps(),
            'others' => collect($this->pages->carSlugs())->reject(fn ($s) => $s === $slug)->values(),
        ]);
    }

    public function places(): View
    {
        return view('site.landing.places', $this->shared());
    }

    public function place(string $slug, HowItWorks $how): View
    {
        abort_unless(in_array($slug, $this->pages->placeSlugs(), true), 404);
        $place = LandingPages::PLACES[$slug];
        $location = $this->pages->location($slug);

        return view('site.landing.place', $this->shared() + [
            'slug' => $slug,
            'place' => $place,
            'location' => $location,
            'zips' => collect($place['zips'] ?? [])->map(fn (string $towns, int $zip) => ['zip' => (string) $zip, 'towns' => $towns, 'fee' => $this->facts->areaFee((string) $zip)])->values(),
            'steps' => $how->steps(),
        ]);
    }

    /** @return array<string, mixed> */
    private function shared(): array
    {
        return [
            'facts' => $this->facts,
            'landing' => $this->pages,
            'updated' => $this->public->lastModified(),
            'classesAll' => $this->catalog->classes(),
            'office' => $this->catalog->office(),
            'airports' => $this->facts->airports(),
        ];
    }
}
