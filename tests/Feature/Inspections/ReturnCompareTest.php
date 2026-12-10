<?php

use App\Domain\Inspections\ChargeLine;
use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Inspections\ReturnCharges;
use App\Domain\Inspections\ReturnCompare;
use App\Filament\Pages\ReturnCompare as ReturnComparePage;
use App\Models\Inspection;
use App\Models\ReservationLine;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/* Figma A07b "Return compare" (388:2937): pickup vs return, new damage, miles, fuel and cleaning, "Add these charges". */

beforeEach(function () {
    Storage::fake('inspections');
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-14 16:00');
    $this->clerk = counterStaff();
    $this->actingAs($this->clerk);
    $car = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')
        ->create(['unit_number' => 'Unit 3', 'plate' => 'MUS003', 'odometer' => 12480, 'tank_gallons' => 16]);
    $this->reservation = reservationWithAgreement('DRC-10460', 'Riley J. Brooks', '2027-06-11 15:00')->reservation;
    $this->reservation->update(['vehicle_id' => $car->id]);

    $make = fn (InspectionKind $kind, int $miles, Fuel $fuel, string $clean) => Inspection::create([
        'reservation_id' => $this->reservation->id, 'vehicle_id' => $car->id, 'kind' => $kind, 'status' => InspectionStatus::Completed,
        'step' => 5, 'odometer' => $miles, 'fuel' => $fuel, 'cleanliness' => $clean, 'staff_id' => $this->clerk->id, 'completed_at' => now(),
        'checks' => [], 'conditions' => [],
    ]);
    $this->pickup = $make(InspectionKind::Pickup, 12480, Fuel::Full, 'good');
    $old = $this->pickup->damages()->create(['number' => 1, 'side' => 'left', 'x' => 80, 'y' => 55, 'kind' => 'scratch', 'part' => 'Left rear bumper']);
    $this->return = $make(InspectionKind::Return, 12912, Fuel::Half, 'fair');
    $this->return->damages()->create(['number' => 1, 'side' => 'left', 'x' => 80, 'y' => 55, 'kind' => 'scratch', 'part' => 'Left rear bumper', 'carried_from_id' => $old->id]);
    $this->return->damages()->create(['number' => 2, 'side' => 'front', 'x' => 40, 'y' => 85, 'kind' => 'scratch', 'part' => 'Front bumper', 'cost_cents' => 18000]);
});

it('compares miles, fuel, cleaning and new damage', function () {
    $compare = app(ReturnCompare::class)->for($this->return);

    expect($compare->milesDriven)->toBe(432)
        ->and($compare->fuelQuartersDown)->toBe(2)
        ->and($compare->cleaningWorse)->toBeTrue()
        ->and($compare->newDamages->pluck('number')->all())->toBe([2]);
});

it('prices charges only from the rules, and never invents a price', function () {
    $lines = collect(app(ReturnCompare::class)->for($this->return)->charges)->keyBy('key');

    expect($lines['damage-2']->amountCents)->toBe(18000)
        ->and($lines['fuel']->amountCents)->toBeNull()->and($lines['fuel']->missing)->toBe('Set the refuel charge in rule 9 first.')
        ->and($lines['cleaning']->amountCents)->toBeNull()
        ->and($lines->has('mileage'))->toBeFalse();
});

it('prices fuel, miles and cleaning from the rules when they are set', function () {
    setPolicy('trip.fuel_rule', 'same_level');
    setPolicy('money.refuel_charge_cents', 1200);
    setPolicy('money.refuel_charge_per', 'eighth');
    setPolicy('trip.mileage_allowance_miles', 100);
    setPolicy('trip.mileage_allowance_per', 'day');
    setPolicy('money.mileage_overage_cents', 25);
    setPolicy('money.cleaning_fee_cents', 7500);

    $compare = app(ReturnCompare::class)->for($this->return);
    $lines = collect($compare->charges)->keyBy('key');

    expect($compare->milesAllowed)->toBe(300)
        ->and($lines['fuel']->amountCents)->toBe(4 * 1200)
        ->and($lines['mileage']->amountCents)->toBe(132 * 25)->and($lines['mileage']->label)->toBe('132 miles over the allowance')
        ->and($lines['cleaning']->amountCents)->toBe(7500);

    setPolicy('money.refuel_charge_per', 'gallon');
    expect(collect(app(ReturnCompare::class)->for($this->return)->charges)->keyBy('key')['fuel']->amountCents)->toBe(8 * 1200);
});

it('adds the ticked charges to the booking once, as return lines, with 7% tax on cleaning but not damage', function () {
    setPolicy('money.cleaning_fee_cents', 7500);

    Livewire::test(ReturnComparePage::class, ['inspection' => $this->return->id])
        ->assertSee('Return compare · Ford Mustang · FL MUS003')->assertSee('12,480 → 12,912')->assertSee('432 driven')->assertSee('F → 1/2')
        ->assertSee('1 new damage')
        ->set('selected', ['damage-2', 'cleaning', 'fuel'])
        ->assertSee('Sales tax 7% on refuel, miles and cleaning')->assertSee('$5.25')
        ->call('addCharges')
        ->assertHasNoErrors();

    $lines = ReservationLine::query()->orderBy('id')->get();
    expect($lines->pluck('kind')->all())->toBe(['damage', 'cleaning', 'tax'])
        ->and($lines->pluck('amount_cents')->all())->toBe([18000, 7500, 525])
        ->and($lines[2]->label)->toBe('Sales tax 7%')
        ->and($lines->pluck('stage')->unique()->all())->toBe(['return'])
        ->and($lines[0]->inspection_id)->toBe($this->return->id);

    Livewire::test(ReturnComparePage::class, ['inspection' => $this->return->id])
        ->assertSee('Charges added')->call('addCharges');
    expect(ReservationLine::count())->toBe(3);
});

it('adds 7% sales tax on refuel, miles and cleaning, but not on damage (rule 27)', function () {
    setPolicy('money.sales_tax_bps', 700);
    setPolicy('money.return_charges_taxed', ['fuel', 'mileage', 'cleaning', 'late_return']);
    $charges = app(ReturnCharges::class);

    // Spec sample: refuel $24.75 + 12 miles $3.00 + cleaning $45.00 → $72.75 taxed; $180 damage untaxed.
    expect($charges->taxOn([['fuel', 2475], ['mileage', 300], ['cleaning', 4500], ['damage', 18000]]))->toBe(509)
        ->and($charges->taxLabel())->toBe('Sales tax 7%');
});

// ── Rule 11: late return (QA BUG-04) ─ the booking ends 2027-06-14 15:00 UTC; the return started at 16:00.

function lateLine(object $test): ?ChargeLine
{
    return collect(app(ReturnCompare::class)->for($test->return->fresh())->charges)->keyBy('key')->get('late_return');
}

it('rule 11: no late fee inside the grace period', function () {
    setPolicy('trip.late_return_grace_minutes', 60);
    setPolicy('money.late_return_fee_cents', 1500);
    setPolicy('money.late_return_fee_per', 'hour');

    expect(lateLine($this))->toBeNull();
});

it('rule 11: after the grace period, charges every started hour from the booked return time', function () {
    setPolicy('trip.late_return_grace_minutes', 30);
    setPolicy('money.late_return_fee_cents', 1500);
    setPolicy('money.late_return_fee_per', 'hour');
    $this->return->update(['created_at' => '2027-06-14 17:10:00']);

    $line = lateLine($this);
    expect($line->kind)->toBe('late_return')
        ->and($line->label)->toBe('Late return · 3 hours')
        ->and($line->amountCents)->toBe(4500)
        ->and($line->quantity)->toBe(3);
});

it('rule 11: charges per started day when the owner chose per day', function () {
    setPolicy('trip.late_return_grace_minutes', 60);
    setPolicy('money.late_return_fee_cents', 5000);
    setPolicy('money.late_return_fee_per', 'day');
    $this->return->update(['created_at' => '2027-06-15 17:00:00']);

    expect(lateLine($this)->label)->toBe('Late return · 2 days')->and(lateLine($this)->amountCents)->toBe(10000);
});

it('rule 11: a self-service drop-off counts from when the renter dropped the car off', function () {
    setPolicy('trip.late_return_grace_minutes', 30);
    setPolicy('money.late_return_fee_cents', 1500);
    setPolicy('money.late_return_fee_per', 'hour');
    $this->reservation->update(['dropped_off_at' => '2027-06-14 15:20:00']);
    $this->return->update(['created_at' => '2027-06-14 19:00:00']);

    expect(lateLine($this))->toBeNull();
});

it('rule 11: never invents a late fee the owner has not set', function () {
    setPolicy('trip.late_return_grace_minutes', 30);
    setPolicy('money.late_return_fee_cents', null);

    expect(lateLine($this)->amountCents)->toBeNull()->and(lateLine($this)->missing)->toBe('Set the late fee in rule 11 first.');
});

it('rule 11 + 27: the late fee is added with sales tax', function () {
    setPolicy('money.sales_tax_bps', 700);
    setPolicy('money.return_charges_taxed', ['late_return']);
    setPolicy('trip.late_return_grace_minutes', 30);
    setPolicy('money.late_return_fee_cents', 2000);
    setPolicy('money.late_return_fee_per', 'hour');

    Livewire::test(ReturnComparePage::class, ['inspection' => $this->return->id])
        ->assertSee('Late return · 1 hour')
        ->set('selected', ['late_return'])
        ->call('addCharges')
        ->assertHasNoErrors();

    expect(ReservationLine::query()->orderBy('id')->get()->map(fn ($l) => [$l->kind, $l->amount_cents])->all())
        ->toBe([['late_return', 2000], ['tax', 140]]);
});
