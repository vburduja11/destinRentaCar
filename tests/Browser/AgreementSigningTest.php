<?php

use App\Domain\Agreements\AgreementStatus;
use App\Models\Agreement;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\URL;

/* Booking step 7 (Figma 316:1768) and the counter iPad (Figma 391:3011) in a real browser: tap initials, draw, sign. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->agreement = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', LocalTime::now()->addDays(10)->setTime(10, 0)->utc()->toDateTimeString());
});

/** Draws a wavy line on the signature pad inside $scope with pointer events, like a finger would. */
function drawSignature(object $page, string $scope = ''): void
{
    $page->script(<<<JS
        (() => {
            const canvas = document.querySelector('{$scope} canvas');
            const r = canvas.getBoundingClientRect();
            const at = (x, y) => ({ clientX: r.left + r.width * x, clientY: r.top + r.height * y, pointerId: 1, bubbles: true });
            canvas.dispatchEvent(new PointerEvent('pointerdown', at(0.1, 0.6)));
            for (let i = 1; i <= 40; i++) canvas.dispatchEvent(new PointerEvent('pointermove', at(0.1 + i * 0.015, 0.6 - Math.sin(i / 3) * 0.25)));
            canvas.dispatchEvent(new PointerEvent('pointerup', at(0.7, 0.6)));
        })()
    JS);
}

it('signs the agreement online with initials, a drawn signature and consent (1440)', function () {
    setPolicy('booking.signing', 'online');
    $url = URL::signedRoute('booking.agreement', ['number' => 'DRC-10458']);

    $page = visit($url)->resize(1440, 1100)
        ->assertSee('Sign your rental agreement')
        ->assertSee('is primary for the limits of liability')
        ->click('Sign and finish')
        ->assertSee('Initial “Fuel and refuel charge”.')
        ->assertSee('Sign in the box with your finger or mouse.');

    foreach (['Fuel and refuel charge', 'Damage and cleaning', 'Prohibited uses: smoking, pets, off-road driving, leaving Florida', 'Your own insurance is primary'] as $term) {
        $page->click('button[aria-label="Initial: '.$term.'"]');
    }
    drawSignature($page);
    $page->assertSee('JAR')
        ->click('I agree to sign electronically. My e-signature has the same effect as a handwritten one.')
        ->click('Sign and finish')
        ->assertSee('See you on the Emerald Coast')
        ->assertSee('Agreement signed')
        ->assertNoJavaScriptErrors();

    $signed = Agreement::sole();
    expect($signed->status)->toBe(AgreementStatus::Signed)->and($signed->signed_via)->toBe('online');
    expect(count($signed->renter_signature[0]))->toBeGreaterThan(10);
});

it('passes the accessibility check on the signing page (390)', function () {
    setPolicy('booking.signing', 'online');

    visit(URL::signedRoute('booking.agreement', ['number' => 'DRC-10458']))->resize(390, 844)
        ->assertSee('Initial the key terms')
        ->wait(1) // let the step's fade-in finish so axe measures the final colours
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('signs at the counter on the iPad with the renter and the clerk (1194)', function () {
    $this->actingAs(counterStaff());

    $page = visit('/admin/agreements/'.$this->agreement->id.'/sign')->resize(1194, 834)
        ->assertSee('Rental agreement RA-10458')
        ->assertSee('Key terms · renter initials each one');
    foreach (['Fuel and refuel charge', 'Damage and cleaning', 'Prohibited uses: smoking, pets, off-road driving, leaving Florida', 'Your own insurance is primary'] as $term) {
        $page->click('button[aria-label="Renter initials: '.$term.'"]');
    }
    drawSignature($page, 'section[aria-label^="Renter"]');
    drawSignature($page, 'section[aria-label^="Clerk"]');
    $page->click('I checked the car and the damage marked at pickup')
        ->click('Finish & save signed copy')
        ->assertSee('RA-10458 signed')
        ->assertSee('RA-10458 · version 1')
        ->assertSee('counter iPad')
        ->assertNoJavaScriptErrors();

    expect(Agreement::sole()->clerk_signature)->not->toBeEmpty();
});

it('keeps each signature on its own pad when the renter and the clerk sign on one iPad', function () {
    $this->actingAs(counterStaff());
    $page = visit('/admin/agreements/'.$this->agreement->id.'/sign')->resize(1194, 834)->assertSee('Rental agreement RA-10458');

    drawSignature($page, 'section[aria-label^="Renter"]');
    $ink = $page->script(<<<'JS'
        (() => [...document.querySelectorAll('section[x-data] canvas')].map((c) => {
            const d = c.getContext('2d').getImageData(0, 0, 600, 200).data;
            let n = 0;
            for (let i = 3; i < d.length; i += 4) if (d[i]) n++;
            return n;
        }))()
    JS);

    expect($ink[0])->toBeGreaterThan(0)   // renter pad has the drawing
        ->and($ink[1])->toBe(0);          // clerk pad is still empty
    $page->assertSee('Waiting');
});
