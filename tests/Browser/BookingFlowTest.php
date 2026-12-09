<?php

use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    setPolicy('money.sales_tax_bps', 750);
    setPolicy('booking.addon_pricing', 'per_trip');
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create();
    $cooler = Addon::firstWhere('slug', 'cooler');
    $cooler->update(['price_cents' => 1000]);
    AddonUnit::factory()->for($cooler)->count(2)->create();

    $pickup = LocalTime::now()->addDays(10)->setTime(10, 0);
    $this->url = '/book?'.http_build_query([
        'pickup' => $pickup->format('Y-m-d\TH:i'),
        'return' => $pickup->addDays(3)->format('Y-m-d\TH:i'),
    ]);
});

function walkToDrivers($page, bool $desktop): void
{
    $next = $desktop ? 'aside button[wire\\:click="next"]' : 'div.fixed button[wire\\:click="next"]';

    $page->assertSee('Choose your ride')
        ->click('button[aria-label="Select this car: Ford Mustang or Similar"]')
        ->assertSee('Enhance your trip')
        ->assertSee('Held for you')
        ->click($desktop ? 'article button[aria-label="Add Cooler"]' : 'li[wire\\:key^="m-addon"] button[aria-label="Add Cooler"]')
        ->assertSee('1 left for your dates')
        ->click($next)
        ->assertSee('Who is driving?')
        ->click($next)
        ->assertSee('The legal name field is required.')
        ->type('#f-renter-name', 'Jordan A. Reyes')
        ->fill('#f-renter-dob', '1990-04-18')
        ->type('#f-renter-email', 'jordan.reyes@example.com')
        ->type('#f-renter-phone', '(555) 555-0142')
        ->type('#f-renter-address', '100 Example St, Springfield, IL 62701')
        ->type('#f-license-number', 'D000-0000-0000')
        ->select('#f-license-state', 'Illinois, USA')
        ->fill('#f-license-expires', '2029-04-18')
        ->check('input[wire\\:model="consent"]')
        ->click($next)
        // Photos are required. Pest's test server can't receive uploads yet, so the photo upload and the review
        // step are covered by tests/e2e/booking.spec.js (real server) and the Livewire feature tests.
        ->assertSee('Add a photo of your driver’s license.')
        ->assertSee('Add a photo of your insurance card.')
        ->assertSee('Drag and drop or browse');
}

it('books from vehicle to the drivers step on desktop (1440)', function () {
    $page = visit($this->url)->resize(1440, 900);

    walkToDrivers($page, desktop: true);

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

it('books from vehicle to the drivers step on a phone (390)', function () {
    $page = visit($this->url)->resize(390, 844);

    walkToDrivers($page, desktop: false);

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

it('shows the 404 page with no console errors', function () {
    visit('/no-such-page')->assertSee('We got stuck in the sand.')->assertNoJavaScriptErrors();
});
