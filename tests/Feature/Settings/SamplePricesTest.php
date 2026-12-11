<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Addon;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Setting;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;

/* Owner, Dec 10: seed sample prices everywhere so nothing shows "to be confirmed" while testing. Still owner-confirmed. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

it('fills every open price and rule, all still waiting for the owner', function () {
    (new SamplePricesSeeder)->run();
    $policy = app(Policy::class);

    $agency = collect(PolicyCatalog::agencyFields())->map->key->all();   // the agency's own settings (SEO phase 2)
    $open = collect(PolicyCatalog::allFields())->reject(fn ($f) => in_array($f->key, $agency, true))
        ->filter(fn ($f) => $policy->get($f->key) === null)->map(fn ($f) => $f->key)->values()->all();
    // The owner's own answers and IDs stay empty: no sample is invented for them.
    expect($open)->toEqualCanonicalizing(['business.legal_name', 'business.whatsapp', 'business.facebook_url', 'business.instagram_url', 'system.live_keys_override_reason',
        'site.golf_cart_rules', 'site.passenger_van_license'])
        ->and(Setting::firstWhere('key', 'money.cleaning_fee_cents')->status)->toBe(SettingStatus::NeedsClientApproval)
        ->and(Addon::whereNull('price_cents')->count())->toBe(0)
        ->and(Location::where('type', 'airport')->whereNull('delivery_fee_cents')->count())->toBe(0)
        ->and(DeliveryZone::count())->toBe(3);
});

it('never overwrites an answer the owner already saved', function () {
    Setting::where('key', 'money.cleaning_fee_cents')->update(['value' => json_encode(9900)]);
    Addon::where('slug', 'cooler')->update(['price_cents' => 500]);
    app(Policy::class)->flush();

    (new SamplePricesSeeder)->run();

    expect(app(Policy::class)->get('money.cleaning_fee_cents'))->toBe(9900)
        ->and(Addon::firstWhere('slug', 'cooler')->price_cents)->toBe(500);
});
