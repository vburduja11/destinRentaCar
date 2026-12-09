<?php

use App\Domain\Fleet\FleetSummary;
use App\Domain\Fleet\VehicleStatus;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use App\Models\VehicleClass;
use Illuminate\Database\QueryException;

it('keeps unit numbers unique', function () {
    Vehicle::factory()->create(['unit_number' => 'Unit 3']);

    Vehicle::factory()->create(['unit_number' => 'Unit 3']);
})->throws(QueryException::class);

it('soft deletes vehicles and extras', function () {
    $car = Vehicle::factory()->create();
    $extra = Addon::factory()->create();
    $car->delete();
    $extra->delete();

    expect(Vehicle::withTrashed()->find($car->id)->trashed())->toBeTrue()
        ->and(Addon::withTrashed()->find($extra->id)->trashed())->toBeTrue();
});

it('refuses to delete a class that still has cars', function () {
    $class = VehicleClass::factory()->create();
    Vehicle::factory()->for($class, 'vehicleClass')->create();

    $class->delete();
})->throws(QueryException::class);

it('uses the Figma fleet statuses with their badge tones', function () {
    expect(collect(VehicleStatus::cases())->map->label()->all())
        ->toBe(['Ready', 'Out', 'Cleaning', 'Maintenance', 'Out of service', 'Retired'])
        ->and(VehicleStatus::Available->tone())->toBe('success')
        ->and(VehicleStatus::Rented->tone())->toBe('accent')
        ->and(VehicleStatus::Cleaning->tone())->toBe('warning')
        ->and(VehicleStatus::Maintenance->tone())->toBe('neutral');
});

it('sums up the fleet for the page header, leaving retired cars out', function () {
    Vehicle::factory()->count(2)->create(['status' => VehicleStatus::Available]);
    Vehicle::factory()->create(['status' => VehicleStatus::Rented]);
    Vehicle::factory()->create(['status' => VehicleStatus::Maintenance]);
    Vehicle::factory()->create(['status' => VehicleStatus::Retired]);

    expect(app(FleetSummary::class)->line())->toBe('4 cars · 1 out now · 2 ready · 1 in maintenance');
});

it('shows the next block on a car card, in Central Time', function () {
    $car = Vehicle::factory()->create();
    VehicleBlock::factory()->for($car)->create([
        'reason' => 'Oil change',
        'starts_at' => '2027-06-12 15:00:00', // UTC → 10:00 AM CDT
        'ends_at' => '2027-06-12 20:00:00',
    ]);

    $this->travelTo('2027-06-10 12:00:00');

    expect($car->fresh()->nextEventLine())->toBe('Oil change · Jun 12');
});

it('counts extra units by status for the catalog cards', function () {
    $seat = Addon::factory()->create(['name' => 'Child seat']);
    AddonUnit::factory()->for($seat)->count(5)->create(['status' => 'available']);
    AddonUnit::factory()->for($seat)->create(['status' => 'cleaning']);
    AddonUnit::factory()->for($seat)->create(['status' => 'retired']);

    expect($seat->availableUnits())->toBe(5)
        ->and($seat->units()->count())->toBe(7);
});

it('logs changes to a car in the activity log', function () {
    $this->actingAs(owner());
    $car = Vehicle::factory()->create(['status' => VehicleStatus::Available]);
    $car->update(['status' => VehicleStatus::Maintenance]);

    expect($car->activitiesAsSubject()->latest('id')->first()->attribute_changes['attributes']['status'])->toBe('maintenance');
});
