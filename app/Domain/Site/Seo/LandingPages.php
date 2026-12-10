<?php

namespace App\Domain\Site\Seo;

use App\Domain\Site\SiteCatalog;
use App\Models\Location;
use App\Models\VehicleClass;
use Illuminate\Support\Collection;

/**
 * The search landing pages: one per car type (/cars/…) and one per place (/locations/…).
 * A page exists only while it has something real to show: an active class, an airport that is offered,
 * or address delivery switched on. Groupings follow the categories on the old destinrentacar.com.
 */
final class LandingPages
{
    /**
     * Car type pages. `categories` pick classes by type; `classes` by slug (the old site's "Luxury" held the C-Class).
     *
     * @var array<string, array{label: string, noun: string, categories?: list<string>, classes?: list<string>}>
     */
    public const CARS = [
        'suv-rental' => ['label' => 'SUV Rental', 'noun' => 'SUV', 'categories' => ['suv']],
        'minivan-rental' => ['label' => 'Minivan Rental', 'noun' => 'minivan', 'categories' => ['minivan']],
        'convertible-sports-car-rental' => ['label' => 'Sports Car Rental', 'noun' => 'sports car', 'categories' => ['sport']],
        'luxury-car-rental' => ['label' => 'Luxury Car Rental', 'noun' => 'luxury car', 'classes' => ['mercedes-benz-c-class']],
        'passenger-van-rental' => ['label' => 'Passenger Van Rental', 'noun' => 'passenger van', 'categories' => ['passenger_van']],
        'cargo-van-rental' => ['label' => 'Cargo Van Rental', 'noun' => 'cargo van', 'categories' => ['cargo_van']],
        'golf-cart-rental' => ['label' => 'Golf Cart Rental', 'noun' => 'golf cart', 'categories' => ['golf_car']],
        'sedan-rental' => ['label' => 'Sedan Rental', 'noun' => 'sedan', 'categories' => ['sedan']],
    ];

    /**
     * Place pages. Airports are Locations (fees and handoff from the settings). Areas are priced by the delivery
     * rings, from their ZIP codes (public USPS ZIPs for each town). PHP turns the ZIP keys into ints.
     *
     * @var array<string, array{name: string, location?: string, zips?: array<int, string>}>
     */
    public const PLACES = [
        'destin-fort-walton-beach-airport-vps' => ['name' => 'Destin–Fort Walton Beach Airport (VPS)', 'location' => 'vps'],
        'northwest-florida-beaches-airport-ecp' => ['name' => 'Northwest Florida Beaches International Airport (ECP)', 'location' => 'ecp'],
        'destin-executive-airport-dts' => ['name' => 'Destin Executive Airport (DTS)', 'location' => 'dts'],
        'miramar-beach' => ['name' => 'Miramar Beach', 'zips' => ['32550' => 'Miramar Beach']],
        '30a' => ['name' => '30A', 'zips' => ['32459' => 'Santa Rosa Beach, Seaside, Grayton Beach and WaterColor', '32461' => 'Rosemary Beach and Inlet Beach']],
        'destin' => ['name' => 'Destin', 'zips' => ['32541' => 'Destin']],
    ];

    /** Old destinrentacar.com category ids → new paths. 11 is the pontoon boat and 19 "Beach fun" held the Wrangler. */
    public const OLD_CATEGORIES = [
        11 => '/book', 12 => '/cars/passenger-van-rental', 13 => '/cars/sedan-rental', 14 => '/cars/convertible-sports-car-rental',
        15 => '/cars/minivan-rental', 16 => '/cars/luxury-car-rental', 17 => '/cars/golf-cart-rental', 18 => '/cars/suv-rental',
        19 => '/cars/suv-rental', 20 => '/cars/cargo-van-rental',
    ];

    /** Old /en/single-car/{slug}-or-similar → class slug where it differs. */
    private const OLD_CAR_SLUGS = ['ford-transit' => 'ford-transit-cargo', 'titan-6-ev' => 'titan-6-ev-golf-car'];

    public function __construct(private readonly SiteCatalog $catalog) {}

    /** @return Collection<int, VehicleClass> */
    public function classesFor(string $slug): Collection
    {
        $page = self::CARS[$slug] ?? null;
        if ($page === null) {
            return collect();
        }

        return $this->catalog->classes()->filter(fn (VehicleClass $c) => in_array($c->category->value, $page['categories'] ?? [], true)
            || in_array($c->slug, $page['classes'] ?? [], true))->values();
    }

    /** @return list<string> */
    public function carSlugs(): array
    {
        return array_values(array_filter(array_keys(self::CARS), fn (string $s) => $this->classesFor($s)->isNotEmpty()));
    }

    public function location(string $slug): ?Location
    {
        $code = self::PLACES[$slug]['location'] ?? null;

        return $code === null ? null : $this->catalog->locations()->firstWhere('code', $code);
    }

    /** @return list<string> */
    public function placeSlugs(): array
    {
        return array_values(array_filter(array_keys(self::PLACES), function (string $slug) {
            $place = self::PLACES[$slug];
            if (isset($place['location'])) {
                return $this->location($slug) !== null;
            }

            // Miramar Beach is the office's town; the other areas need address delivery.
            return $slug === 'miramar-beach' ? $this->catalog->office() !== null : $this->catalog->offersCustomPlace();
        }));
    }

    /** The place page for an airport code ("vps"), when that page is live. */
    public function slugForLocation(string $code): ?string
    {
        foreach ($this->placeSlugs() as $slug) {
            if ((self::PLACES[$slug]['location'] ?? null) === $code) {
                return $slug;
            }
        }

        return null;
    }

    public function isAirport(string $slug): bool
    {
        return isset(self::PLACES[$slug]['location']);
    }

    /** The car page that shows a class, for links from elsewhere. */
    public function carSlugForClass(VehicleClass $class): ?string
    {
        foreach ($this->carSlugs() as $slug) {
            if ($this->classesFor($slug)->contains('id', $class->id)) {
                return $slug;
            }
        }

        return null;
    }

    /** Where an old destinrentacar.com/en path now lives. */
    public function oldPath(string $path, ?string $slug = null): string
    {
        if (preg_match('#^en/category/(\d+)#', $path, $m)) {
            return self::OLD_CATEGORIES[(int) $m[1]] ?? '/';
        }
        if (preg_match('#^en/single-car/([a-z0-9-]+?)(?:-or-similar)?$#', $path, $m)) {
            $classSlug = self::OLD_CAR_SLUGS[$m[1]] ?? $m[1];
            $class = VehicleClass::query()->where('slug', $classSlug)->first();
            $page = $class ? $this->carSlugForClass($class) : null;

            return $page ? "/cars/{$page}" : '/book';
        }

        return '/';
    }
}
