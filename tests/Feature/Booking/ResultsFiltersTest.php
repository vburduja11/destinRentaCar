<?php

use App\Livewire\Booking\BookingFlow;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

/*
| QA BUG-13 / spec §5 step 01: results filters (price, seats, features, as URL parameters) and
| "Continue on your phone" (spec 03: a QR link that works for 15 minutes).
*/

beforeEach(function () {
    Storage::fake('licenses');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    $this->mustang = VehicleClass::firstWhere('slug', 'ford-mustang');
    Vehicle::factory()->for($this->mustang, 'vehicleClass')->create();
    $this->trip = ['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'];
});

function shownSlugs(array $query): array
{
    return Livewire::withQueryParams($query)->test(BookingFlow::class)->instance()->shown()->pluck('class.slug')->sort()->values()->all();
}

it('offers price, seat and feature filters built from the fleet itself', function () {
    $options = Livewire::withQueryParams($this->trip)->test(BookingFlow::class)->instance()->filterOptions();

    expect($options['price'])->toBe([10000 => 'Up to $100/day', 15000 => 'Up to $150/day', 50000 => 'Up to $500/day'])
        ->and($options['seats'])->toBe([5 => '5+ seats', 7 => '7+ seats', 10 => '10+ seats'])
        ->and($options['features'])->toBe(['electric' => 'Electric', 'doors4' => '4+ doors']);
});

it('filters by the most per day', function () {
    expect(shownSlugs($this->trip + ['max_price' => '10000']))
        ->toBe(['chrysler-pacifica', 'ford-expedition-max', 'ford-mustang', 'ford-transit-cargo', 'jeep-wrangler', 'toyota-camry']);
});

it('filters by seats', function () {
    expect(shownSlugs($this->trip + ['seats' => '7']))->toBe(['bentley-grand-tourer', 'chrysler-pacifica', 'ford-transit-passenger-xl']);
});

it('filters by features, all of them at once', function () {
    expect(shownSlugs($this->trip + ['features' => 'electric']))->toBe(['titan-6-ev-golf-car'])
        ->and(shownSlugs($this->trip + ['features' => 'doors4', 'max_price' => '10000', 'type' => 'suv']))->toBe(['ford-expedition-max', 'jeep-wrangler']);
});

it('keeps the filters in the address and clears them in one click', function () {
    Livewire::withQueryParams($this->trip)->test(BookingFlow::class)
        ->set('seats', '7')->assertSet('seats', '7')
        ->call('toggleFeature', 'electric')->assertSet('features', 'electric')
        ->assertSee('No cars match these filters.')->assertSee('Clear filters')
        ->call('clearFilters')->assertSet('seats', '')->assertSet('features', '')->assertSet('maxPrice', '');

    $this->get('/book?'.http_build_query($this->trip + ['seats' => '7']))->assertOk()
        ->assertSee('Chrysler Pacifica')->assertDontSee('Toyota Camry');
});

/* ---- Continue on your phone ---- */

function heldFlow(object $test)
{
    return Livewire::withQueryParams($test->trip)->test(BookingFlow::class)
        ->call('select', 'ford-mustang')->call('next')->assertSet('step', 'drivers');
}

it('shows a QR code on the drivers step that continues the booking on a phone for 15 minutes', function () {
    $page = heldFlow($this);
    $hold = ReservationHold::sole();

    $page->assertSee('Continue on your phone')->assertSee('The link works for 15 minutes.')
        ->assertSeeHtml('<svg')->assertSeeHtml('aria-label="QR code: scan it with your phone camera"');
    expect($page->instance()->phoneLink())->toContain('/book/phone/'.$hold->token)->toContain('signature=');
});

it('opens the same held car on the phone at the drivers step', function () {
    heldFlow($this);
    $hold = ReservationHold::sole();
    $link = URL::temporarySignedRoute('book.phone', now()->addMinutes(15), ['token' => $hold->token]);

    $to = $this->get($link)->assertRedirect()->headers->get('Location');
    expect($to)->toContain('/book?')->toContain('class=ford-mustang')->toContain('pickup=2027-06-11T10%3A00')->toContain('pickup_place=office');

    Livewire::withQueryParams(['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office', 'class' => 'ford-mustang'])
        ->test(BookingFlow::class)
        ->assertSet('step', 'drivers')->assertSet('holdToken', $hold->token)->assertSet('chosen', 'ford-mustang');
    expect(ReservationHold::count())->toBe(1);
});

it('refuses the phone link after 15 minutes or once the hold has ended', function () {
    heldFlow($this);
    $hold = ReservationHold::sole();
    $link = URL::temporarySignedRoute('book.phone', now()->addMinutes(15), ['token' => $hold->token]);

    $this->travel(16)->minutes();
    $this->get($link)->assertForbidden();

    $this->travelBack();
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    $hold->update(['released_at' => now()]);
    $this->get(URL::temporarySignedRoute('book.phone', now()->addMinutes(15), ['token' => $hold->token]))
        ->assertStatus(410)->assertSee('This link has run out');
});
