<?php

use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;

/*
| fix/input-validation at 390px: the drivers + insurance step checks fields as the renter leaves them, in the same
| words as the server, keeps what was typed, and moves to the first problem on Continue. Photo uploads and the review
| step are covered by tests/e2e/booking.spec.js and the Livewire feature tests (Pest's server can't take uploads).
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create();
    $pickup = LocalTime::now()->toImmutable()->addDays(10)->setTime(10, 0);
    $this->returnDay = $pickup->addDays(3);
    $this->url = '/book?'.http_build_query(['pickup' => $pickup->format('Y-m-d\TH:i'), 'return' => $this->returnDay->format('Y-m-d\TH:i')]);
});

function phoneAtDrivers(string $url)
{
    $next = 'div.fixed button[wire\\:click="next"]';

    return visit($url)->resize(390, 844)
        ->assertSee('Choose your ride')
        ->click('button[aria-label="Select this car: Ford Mustang or Similar"]')
        ->assertSee('Enhance your trip')
        ->click($next)
        ->assertSee('Who is driving?');
}

it('checks the driver and insurance fields at 390px, in the server\'s words, without losing what was typed', function () {
    $page = phoneAtDrivers($this->url);

    $page->type('#f-renter-name', 'jordan a. reyes')
        ->type('#f-renter-email', 'jordan.reyes@gmial.com')
        ->click('#f-renter-phone')
        ->assertSee('Did you mean')->assertSee('jordan.reyes@gmail.com')
        ->type('#f-renter-phone', '555-0142')
        ->click('#f-renter-address')
        ->assertSee('Enter a real phone number, like (850) 629-9209.')
        ->assertAttribute('#f-renter-phone', 'aria-invalid', 'true')
        ->clear('#f-renter-phone')
        ->type('#f-renter-phone', '8505550142')
        ->click('#f-renter-address')
        ->assertValue('#f-renter-phone', '(850) 555-0142')
        ->assertDontSee('Enter a real phone number')
        ->type('#f-license-number', 'd1#23')
        ->click('#f-renter-address')
        ->assertSee('Use 4–20 letters, numbers or dashes, as on the license.')
        ->fill('#f-license-expires', $this->returnDay->toDateString())
        ->click('#f-renter-address')
        ->assertSee('Your license expires before your trip ends. Please use a valid license.')
        ->fill('#f-renter-insuranceExpires', $this->returnDay->toDateString())
        ->click('#f-renter-address')
        ->assertSee('Your insurance must be active for the whole trip.')
        ->click('div.fixed button[wire\\:click="next"]')
        ->waitForText('Add a photo of your driver’s license.')
        // Typed input is never lost on a failed Continue.
        ->assertValue('#f-renter-email', 'jordan.reyes@gmial.com')
        ->assertValue('#f-license-number', 'D1#23')
        ->assertNoJavaScriptErrors();
});

it('shows the under-25 notice and no horizontal scroll on the drivers step at 390px', function () {
    $page = phoneAtDrivers($this->url);

    $page->fill('#f-renter-dob', LocalTime::now()->toImmutable()->subYears(22)->toDateString())
        ->click('#f-renter-email')
        ->waitForText('Drivers under 25')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});
