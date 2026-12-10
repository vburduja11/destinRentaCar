<?php

namespace App\Http\Controllers\Site;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SeoPage;
use App\Domain\Site\Seo\SiteFacts;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** Local only: the share cards that scripts/share-images.mjs turns into public/images/og/*.jpg. */
class ShareCardController extends Controller
{
    public function __construct(private readonly PublicPages $pages, private readonly LandingPages $landing, private readonly SiteFacts $facts, private readonly BusinessIdentity $business) {}

    public function index(): JsonResponse
    {
        return response()->json(array_map(fn (SeoPage $p) => $p->key, $this->pages->all()));
    }

    public function show(string $key): View
    {
        $page = collect($this->pages->all())->first(fn (SeoPage $p) => $p->key === $key);
        abort_if($page === null, 404);

        $image = asset('images/site/hero-mustang.webp');
        $eyebrow = 'Destin · Miramar Beach · 30A';
        if (str_starts_with($key, 'car-')) {
            $classes = $this->landing->classesFor(Str::after($key, 'car-'));
            $image = $classes->first()?->imageUrl() ?? $image;
            $eyebrow = 'From '.$this->facts->fromPrice($classes).' a day';
        } elseif (str_starts_with($key, 'place-')) {
            $location = $this->landing->location(Str::after($key, 'place-'));
            $fee = $location ? $this->facts->feeEachWay($location) : null;
            $eyebrow = $location ? 'Airport delivery'.($fee ? " · {$fee} each way" : '') : 'Free office pickup or delivery';
        }

        return view('site.share.card', [
            'brand' => $this->business->name(),
            'title' => $this->heading($key) ?? Str::before($page->title, ' · '.$this->business->name()),
            'eyebrow' => $eyebrow,
            'line' => $this->business->addressOneLine(),
            'phone' => $this->business->phone(),
            'image' => $image,
        ]);
    }

    /** The page's headline, as its h1 says it. */
    private function heading(string $key): ?string
    {
        if (str_starts_with($key, 'car-')) {
            return (LandingPages::CARS[Str::after($key, 'car-')]['label'] ?? '').' in Destin, FL';
        }
        if (str_starts_with($key, 'place-')) {
            $slug = Str::after($key, 'place-');
            $name = LandingPages::PLACES[$slug]['name'] ?? '';

            return $this->landing->isAirport($slug) ? "Car rental at {$name}" : "Car rental in {$name}, FL";
        }

        return null;
    }
}
