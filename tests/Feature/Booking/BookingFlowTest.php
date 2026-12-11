<?php

use App\Livewire\Booking\BookingFlow;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Driver;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('licenses');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    setPolicy('money.sales_tax_bps', 750);
    $this->mustang = VehicleClass::firstWhere('slug', 'ford-mustang');
    Vehicle::factory()->for($this->mustang, 'vehicleClass')->create();
    $this->trip = ['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'];
});

function flow(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test(BookingFlow::class);
}

it('opens the vehicle step with the classes free for the dates and real prices', function () {
    $this->get('/book?'.http_build_query($this->trip))
        ->assertOk()
        ->assertSee('Choose your ride')
        ->assertSee('Ford Mustang or Similar')
        ->assertSee('$89')
        ->assertSee('$267.00 for 3 days')
        ->assertDontSee('$XX');
});

it('shows a class with no free car as booked, not as selectable', function () {
    $camry = VehicleClass::firstWhere('slug', 'toyota-camry');

    flow($this->trip)
        ->assertSeeHtml('wire:click="select(\''.$this->mustang->slug.'\')"')
        ->assertDontSeeHtml('wire:click="select(\''.$camry->slug.'\')"')
        ->assertSee('booked for these dates');
});

it('rejects a return before pickup with a clear message', function () {
    flow(['pickup' => '2027-06-14T10:00', 'return' => '2027-06-11T10:00'])
        ->assertSee('The return must be after the pickup.');
});

it('holds the car when chosen and moves on to extras', function () {
    setPolicy('booking.hold_minutes', 15);

    flow($this->trip)
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'extras')
        ->assertSee('Enhance your trip')
        ->assertSee('Held for you');

    expect(ReservationHold::active()->count())->toBe(1)
        ->and(ReservationHold::first()->total_cents)->toBe((int) round((3 * 8900 + 3 * 200) * 1.075));
});

it('still lets a renter walk through when a price is missing, but says it cannot be booked online', function () {
    setPolicy('money.sales_tax_bps', null);

    flow($this->trip)
        ->call('select', 'ford-mustang')
        ->assertSet('step', 'extras')
        ->assertDontSee('Held for you')
        ->assertSee('can’t be booked online yet');

    expect(ReservationHold::count())->toBe(0);
});

it('adds extras within stock and reprices the hold', function () {
    $cooler = Addon::firstWhere('slug', 'cooler');
    $cooler->update(['price_cents' => 1000]);
    AddonUnit::factory()->for($cooler)->count(2)->create();
    setPolicy('booking.addon_pricing', 'per_trip');

    $c = flow($this->trip)->call('select', 'ford-mustang')
        ->call('addExtra', $cooler->id)
        ->assertSet('addons.'.$cooler->id, 1)
        ->assertSee('1 left for your dates');

    expect(ReservationHold::active()->sole()->total_cents)->toBe((int) round((3 * 8900 + 3 * 200 + 1000) * 1.075));

    $c->call('addExtra', $cooler->id)->call('addExtra', $cooler->id)->assertSet('addons.'.$cooler->id, 2);
});

it('checks the renter details before the review', function () {
    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->assertSet('step', 'drivers')
        ->call('next')
        ->assertHasErrors(['renter.name', 'renter.email', 'renter.phone', 'renter.dob', 'license.number', 'consent'])
        ->assertSet('step', 'drivers');
});

it('refuses a renter under the minimum age', function () {
    setPolicy('drivers.min_age', 25);

    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('renter.dob', '2005-01-01')
        ->call('next')
        ->assertHasErrors(['renter.dob' => 'Main driver must be 25 or older']);
});

it('reaches the review with the trip, renter and price breakdown', function () {
    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(850) 555-0142', 'dob' => '1990-04-18', 'address' => '100 Example St, Springfield, IL 62701', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541', 'insurer' => 'Example Mutual', 'policy' => 'EX-0000000', 'insuranceExpires' => '2030-01-01'])
        ->set('license', ['number' => 'D000-0000-0000', 'state' => 'Illinois, USA', 'issued' => '2021-04-18', 'expires' => '2029-04-18'])
        ->set('consent', true)->photo('licensePhoto')->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->assertSet('step', 'review')
        ->assertSee('Check everything before you pay')
        ->assertSee('Jordan A. Reyes')
        ->assertSee('Rental · 3 days × $89.00')
        ->assertSee('$267.00')
        ->assertSee('Sales tax 7.5%')
        ->assertSee('Waiting for staff check')
        ->assertDontSee('D000-0000-0000');
});

it('keeps the insurance company and policy number the renter typed', function () {
    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(850) 555-0142', 'dob' => '1990-04-18', 'address' => '100 Example St, Springfield, IL 62701', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541', 'insurer' => 'Example Mutual', 'policy' => 'EX-0000-4421', 'insuranceExpires' => '2030-01-01'])
        ->set('license', ['number' => 'D000-0000-0000', 'state' => 'Illinois, USA', 'issued' => '', 'expires' => '2029-04-18'])
        ->set('consent', true)->photo('licensePhoto')->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->assertSet('step', 'review');

    $driver = Driver::query()->sole();
    expect($driver->insurer)->toBe('Example Mutual')
        ->and($driver->policy_number)->toBe('EX-0000-4421')
        ->and($driver->license_issued)->toBeNull();
});

it('refuses an expired license', function () {
    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('license.expires', '2027-06-12')
        ->call('next')
        ->assertHasErrors(['license.expires']);
});

it('goes back a step and keeps what was entered', function () {
    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('renter.name', 'Sam R. Ortiz')
        ->call('back')->assertSet('step', 'extras')
        ->call('next')->assertSet('renter.name', 'Sam R. Ortiz');
});

it('rule 3: the insurance wording shows on the review step', function () {
    setPolicy('insurance.wording', 'Bring proof of your own full-coverage car insurance.');

    flow($this->trip)->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Sam R. Ortiz', 'email' => 'sam.ortiz@example.com', 'phone' => '(850) 555-0199', 'dob' => '1988-02-02', 'address' => '1 Example Ave, Springfield, IL 62701', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541', 'insurer' => 'Example Mutual', 'policy' => 'EM-1234', 'insuranceExpires' => '2030-01-01'])
        ->set('license', ['number' => 'X1234567', 'state' => 'Illinois, USA', 'issued' => '', 'expires' => '2030-01-01'])
        ->set('consent', true)->photo('licensePhoto')->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->assertSee('Bring proof of your own full-coverage car insurance.');
});
