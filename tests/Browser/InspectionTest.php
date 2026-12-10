<?php

use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Inspections\InspectionStatus;
use App\Models\Inspection;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;

/* Figma A07 (388:2714) and A07b (388:2937) on the iPad: tap the diagram to mark damage, sign, compare. */

beforeEach(function () {
    Storage::fake('inspections');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->clerk = counterStaff();
    $this->actingAs($this->clerk);
    $this->car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')
        ->create(['unit_number' => 'Unit 12', 'plate' => 'MUS012', 'odometer' => 12480, 'body_type' => 'coupe', 'tank_gallons' => 16]);
    $this->reservation = readyForPickup(reservationWithAgreement('DRC-10458', 'Jordan A. Reyes', LocalTime::now()->addHour()->utc()->toDateTimeString())->reservation);
});

it('marks damage by tapping the diagram and signs the pickup on the iPad (1194)', function () {
    $inspection = app(Inspections::class)->start($this->reservation, InspectionKind::Pickup, $this->clerk);
    $inspection->update(['vehicle_id' => $this->car->id, 'odometer' => 12480, 'fuel' => Fuel::Full, 'checks' => [], 'step' => 3]);

    $page = visit('/admin/inspections/'.$inspection->id)->resize(1194, 834)
        ->assertSee('Pickup inspection · Ford Mustang · FL MUS012')
        ->assertSee('Tap any side where you see damage')
        ->click('[aria-label="Mark damage on the left side"]')
        ->assertSee('New damage on the left side')
        ->click('Scratch')
        ->type('[placeholder="Left rear bumper"]', 'Left rear bumper')
        ->click('Mark damage')
        ->assertSee('Scratch · Left rear bumper')
        ->click('Next')
        ->assertSee('Everything is Good unless you change it.')
        ->click('Next')
        ->assertSee('Check with the renter')
        ->assertNoJavaScriptErrors();

    $page->script(<<<'JS'
        (() => {
            const canvas = document.querySelector('canvas');
            const r = canvas.getBoundingClientRect();
            const at = (x, y) => ({ clientX: r.left + r.width * x, clientY: r.top + r.height * y, pointerId: 1, bubbles: true });
            canvas.dispatchEvent(new PointerEvent('pointerdown', at(0.1, 0.6)));
            for (let i = 1; i <= 40; i++) canvas.dispatchEvent(new PointerEvent('pointermove', at(0.1 + i * 0.015, 0.6 - Math.sin(i / 3) * 0.25)));
            canvas.dispatchEvent(new PointerEvent('pointerup', at(0.7, 0.6)));
        })()
    JS);
    $page->click('Finish inspection')->assertSee('Pickup inspection done')->assertNoJavaScriptErrors();

    expect($inspection->fresh()->status)->toBe(InspectionStatus::Completed)
        ->and($inspection->damages()->sole()->side)->toBe('left');
});

it('shows the return compare with the new damage and the charges (1194)', function () {
    $make = fn (InspectionKind $kind, int $miles, Fuel $fuel) => Inspection::create([
        'reservation_id' => $this->reservation->id, 'vehicle_id' => $this->car->id, 'kind' => $kind, 'status' => InspectionStatus::Completed,
        'step' => 5, 'odometer' => $miles, 'fuel' => $fuel, 'cleanliness' => 'good', 'staff_id' => $this->clerk->id, 'completed_at' => now(), 'checks' => [], 'conditions' => [],
    ]);
    $make(InspectionKind::Pickup, 12480, Fuel::Full);
    $return = $make(InspectionKind::Return, 12912, Fuel::Half);
    $return->damages()->create(['number' => 1, 'side' => 'front', 'x' => 40, 'y' => 85, 'kind' => 'scratch', 'part' => 'Front bumper', 'cost_cents' => 18000]);

    visit('/admin/inspections/'.$return->id.'/compare')->resize(1194, 834)
        ->assertSee('Return compare · Ford Mustang · FL MUS012')->assertSee('1 new damage')->assertSee('432 driven')
        ->assertSee('New damage #1 · scratch · front bumper')->assertSee('$180.00')
        ->click('Add 1 charge')
        ->assertSee('Charges added')
        ->assertNoJavaScriptErrors()
        ->wait(1)
        ->assertNoAccessibilityIssues();
});
