<?php

use App\Domain\Deposits\Deposits;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;

/* Figma A12 (396:4521) at 1440: deposits held by expiry, the capture dialog, axe clean. */

it('shows the deposits held and the capture dialog like Figma A12', function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    setPolicy('money.deposit_default_cents', 25000);
    $deposits = app(Deposits::class);
    $first = null;
    foreach ([['DRC-10460', 'Riley J. Brooks', 20], ['DRC-10462', 'Morgan Patel', 50], ['DRC-10458', 'Jordan A. Reyes', 150], ['DRC-10463', 'Casey Lin', 170]] as [$number, $name, $hours]) {
        $reservation = bookingWithSavedCard($this, $number, $name, LocalTime::now()->subDay()->utc()->toDateTimeString());
        $deposit = $deposits->place($reservation);
        $deposit->update(['expires_at' => now()->addHours($hours)->addMinutes(30)]);
        $first ??= $deposit;
    }
    $this->actingAs(manager(['name' => 'Sam R. Ortiz']));

    $page = visit('/admin/payments')->resize(1440, 1024)
        ->assertSee('Payments & deposits')->assertSee('#DRC-10460')->assertSee('In 20 h')->assertSee('In 2 days')->assertSee('In 7 days')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues()
        ->screenshot(true, 'p10-deposits');

    $page->click('Capture')
        ->assertSee('Capture deposit · #DRC-10460')
        ->type('[placeholder="$0.00"]', '78.21')
        ->type('[placeholder="New scratch, front bumper · return inspection"]', 'New scratch, front bumper · return inspection #3')
        ->wait(1)
        ->screenshot(true, 'p10-capture')
        ->click('Capture $78.21')
        ->assertSee('Kept $78.21 · #DRC-10460')
        ->assertNoJavaScriptErrors();

    expect($first->fresh()->kept_cents)->toBe(7821);
});
