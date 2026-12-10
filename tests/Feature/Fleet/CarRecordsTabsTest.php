<?php

use App\Domain\Inspections\Fuel;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* The car page tabs Bookings, Inspections and Damage history list the car's real records, each one click from its booking. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->car = Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Titan 6 EV golf car'), 'vehicleClass')->create(['plate' => 'SAMPLE21']);
    $this->trip = Reservation::factory()->create(['number' => 'DRC-10047', 'vehicle_class_id' => $this->car->vehicle_class_id, 'vehicle_id' => $this->car->id,
        'status' => ReservationStatus::Returned, 'pickup_at' => LocalTime::toUtc('2026-12-08 10:00'), 'return_at' => LocalTime::toUtc('2026-12-10 10:00'), 'days' => 2, 'total_cents' => 30174]);
    $make = fn (InspectionKind $kind, int $miles, Fuel $fuel, string $at) => Inspection::create(['reservation_id' => $this->trip->id, 'vehicle_id' => $this->car->id, 'kind' => $kind,
        'status' => InspectionStatus::Completed, 'step' => 5, 'odometer' => $miles, 'fuel' => $fuel, 'cleanliness' => 'good', 'completed_at' => LocalTime::toUtc($at), 'checks' => [], 'conditions' => []]);
    $pickup = $make(InspectionKind::Pickup, 12950, Fuel::Full, '2026-12-08 10:05');
    $old = $pickup->damages()->create(['number' => 1, 'side' => 'left', 'x' => 10, 'y' => 10, 'kind' => 'scratch', 'part' => 'Left rear bumper']);
    $return = $make(InspectionKind::Return, 13000, Fuel::Half, '2026-12-10 10:20');
    $return->damages()->create(['number' => 1, 'side' => 'left', 'x' => 10, 'y' => 10, 'kind' => 'scratch', 'part' => 'Left rear bumper', 'carried_from_id' => $old->id]);
    $return->damages()->create(['number' => 2, 'side' => 'front', 'x' => 50, 'y' => 40, 'kind' => 'dent', 'part' => 'Front bumper']);
    $this->actingAs(manager());
});

it('lists the bookings the car went out on, newest first, linked to the booking', function () {
    Livewire::test(ViewVehicle::class, ['record' => $this->car->id])
        ->assertSeeText('DRC-10047')->assertSee('/admin/reservations/DRC-10047', false)
        ->assertSeeText('Dec 8, 10:00 AM → Dec 10, 10:00 AM')->assertSeeText('2 days')->assertSeeText('$301.74')
        ->assertDontSeeText('No bookings for this car yet');
});

it('lists its pickup and return inspections with miles and fuel', function () {
    $html = Livewire::test(ViewVehicle::class, ['record' => $this->car->id])->call('selectTab', 'inspections')->html();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($text)->toMatch('#Return Dec 10, 10:20 AM DRC-10047 13,000 mi 1/2 .*Pickup Dec 8, 10:05 AM DRC-10047 12,950 mi F #')
        ->not->toContain('No inspections for this car yet');
});

it('lists each damage once, where it was first found and on which booking', function () {
    Livewire::test(ViewVehicle::class, ['record' => $this->car->id])->call('selectTab', 'damage')
        ->assertSeeTextInOrder(['Front bumper', 'Dent', 'New at return', 'DRC-10047', 'Left rear bumper', 'Scratch', 'Found at pickup', 'DRC-10047'])
        ->assertDontSeeText('No damage recorded for this car');
});
