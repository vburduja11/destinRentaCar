<?php

use App\Livewire\Booking\BookingFlow;
use App\Models\DeliveryZone;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\ZipCodeSeeder;
use Livewire\Livewire;

/*
| Delivery to the renter's own spot (rule 15, QA BUG-01): nothing is priced until a 5-digit ZIP is in;
| a ZIP inside a ring books online with the ring's fee, another Florida ZIP is "Call for a quote",
| anything else gets the Florida message. The page never errors.
*/

beforeEach(function () {
    seedSettings();
    $this->seed([FleetCatalogSeeder::class, ZipCodeSeeder::class]);
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    setPolicy('money.sales_tax_bps', 750);
    setPolicy('delivery.places', ['office', 'vps', 'ecp', 'dts', 'custom']);
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create();
    DeliveryZone::create(['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 10, 'delivery_fee_cents' => 2500, 'collection_fee_cents' => 2000]);
    $this->custom = ['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'custom', 'return_place' => 'custom'];
});

it('opens the homepage "your hotel, home or rental" link without an error', function () {
    $this->get(route('book', ['pickup_place' => 'custom', 'return_place' => 'custom']))
        ->assertOk()
        ->assertSee('ZIP code of your spot')
        ->assertSee('Enter the 5-digit ZIP code where we bring the car.');
});

it('shows the rental prices but lets no car be chosen until a ZIP is in', function () {
    Livewire::withQueryParams($this->custom)->test(BookingFlow::class)
        ->assertSee('$89')
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'vehicle');

    expect(ReservationHold::count())->toBe(0);
});

it('books a ZIP inside a ring online, with the ring fee', function () {
    Livewire::withQueryParams($this->custom + ['zip' => '32541', 'address' => '1 Example Resort Way, Destin'])->test(BookingFlow::class)
        ->assertSet('zip', '32541')
        ->assertDontSee('Call for a quote')
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'extras')
        ->assertSet('bookable', true)
        ->assertSee('Delivery · Zone 1')
        ->assertSee('Collection · Zone 1');

    // Rental 3 × $89 + FL surcharge 3 × $2 + delivery $25 + collection $20, plus 7.5% tax.
    expect(ReservationHold::active()->sole()->total_cents)->toBe((int) round((26700 + 600 + 2500 + 2000) * 1.075));
});

it('asks for the street address or hotel once the ZIP is in', function () {
    Livewire::withQueryParams($this->custom + ['zip' => '32541'])->test(BookingFlow::class)
        ->assertSee('Enter the street address or hotel where we bring the car.')
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'vehicle');
});

it('offers a call for a quote for a Florida ZIP outside every ring', function () {
    Livewire::withQueryParams($this->custom + ['zip' => '32301', 'address' => '1 Example St'])->test(BookingFlow::class)
        ->assertSee('Call for a quote')
        ->assertSeeHtml('href="tel:')
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'vehicle');
});

it('refuses a ZIP outside Florida with the Florida message', function () {
    Livewire::withQueryParams($this->custom)->test(BookingFlow::class)
        ->set('zip', '30301')
        ->assertSee('We only deliver in Florida. 30301 is not a Florida ZIP code.');
});

it('shows the ZIP problem on the ZIP field', function () {
    Livewire::withQueryParams($this->custom)->test(BookingFlow::class)
        ->set('zip', '123')
        ->assertSeeHtml('aria-describedby="err-zip"')
        ->assertSee('Enter the 5-digit ZIP code where we bring the car.');
});

// fix/input-validation: ZIP is 5 digits or ZIP+4; anything else is refused before pricing.
it('takes a ZIP+4 and refuses a ZIP that is not 5 digits', function (string $zip, bool $ok) {
    $c = Livewire::withQueryParams($this->custom + ['zip' => $zip, 'address' => '1 Example Resort Way, Destin'])->test(BookingFlow::class);
    $ok ? $c->assertDontSee('Enter the 5-digit ZIP code where we bring the car.')->call('select', 'ford-mustang')->assertSet('step', 'extras')
        : $c->assertSee('Enter the 5-digit ZIP code where we bring the car.');
})->with([
    'ZIP+4' => ['32541-1234', true],
    'four digits' => ['3254', false],
    'letters' => ['3254A', false],
    'bad +4' => ['32541-12', false],
]);

it('refuses a delivery address that is too long', function () {
    Livewire::withQueryParams($this->custom + ['zip' => '32541', 'address' => str_repeat('A', 161)])->test(BookingFlow::class)
        ->assertSee('Keep the address under 160 characters.');
});
