<?php

use App\Livewire\Booking\BookingFlow;
use App\Livewire\Manage\FindBooking;
use App\Models\EmailLog;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/* Notion I8 application security: headers, rate limits, honeypot. */

it('sends security headers on every page, with a content policy for our site and Stripe only', function () {
    $res = $this->get('/');

    $csp = (string) $res->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")->toContain('https://js.stripe.com')->toContain("frame-ancestors 'self'")
        ->toContain("object-src 'none'")->not->toContain('*;');
    $res->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    expect($res->headers->get('Permissions-Policy'))->toContain('camera=(self)');
});

it('adds HSTS only over HTTPS', function () {
    expect($this->get('/')->headers->has('Strict-Transport-Security'))->toBeFalse();
    expect($this->get('https://localhost/')->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

it('keeps the special email preview policy instead of the page policy', function () {
    $this->actingAs(manager());
    $log = EmailLog::create(['kind' => 'c01', 'to' => 'a@example.com', 'subject' => 's', 'html' => '<p>x</p>', 'dedupe_key' => 'x', 'status' => 'sent']);

    $this->get(route('admin.email', $log))->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
});

describe('booking flow limits', function () {
    beforeEach(function () {
        seedSettings();
        $this->seed(FleetCatalogSeeder::class);
        $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
        Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create();
        $this->trip = ['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'];
    });

    it('stops one visitor from holding cars over and over', function () {
        foreach (range(1, BookingFlow::HOLD_LIMIT) as $i) {
            RateLimiter::hit('booking-hold:127.0.0.1', 600);
        }

        Livewire::withQueryParams($this->trip)->test(BookingFlow::class)->call('select', 'ford-mustang')
            ->assertSet('step', 'vehicle')->assertSee('Too many tries');
        expect(ReservationHold::count())->toBe(0);
    });
});

it('ignores a filled-in honeypot on Find my booking', function () {
    Mail::fake();
    Livewire::test(FindBooking::class)->set('number', 'DRC-10001')->set('email', 'jordan.a.reyes@example.com')
        ->set('website', 'http://spam.example.com')->call('sendLink')->assertSet('state', 'sent');

    Mail::assertNothingSent();
});

it('sends the security headers on admin pages too', function () {
    $this->actingAs(manager());
    expect($this->get('/admin')->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");
});

it('lets the iPhone photo converter run its worker, and nothing else from blob:', function () {
    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("worker-src 'self' blob:")
        ->and($csp)->not->toMatch('/script-src[^;]*blob:/');
});
