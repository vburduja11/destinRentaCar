<?php

namespace Database\Seeders;

use App\Domain\Extras\AddonUnitStatus as U;
use App\Domain\Fleet\VehicleCostType;
use App\Domain\Fleet\VehicleStatus as S;
use App\Models\Addon;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Database\Seeder;

/**
 * Local only: fictional cars and extra units so the Fleet and Extras screens can be tried.
 * The real vehicle list comes from the owner (Notion I10 "What the client must provide").
 */
class DemoFleetSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || Vehicle::withTrashed()->exists()) {
            return;
        }

        $cars = [
            ['Unit 12', 'toyota-camry', S::Rented], ['Unit 3', 'ford-mustang', S::Available],
            ['Unit 4', 'chrysler-pacifica', S::Rented], ['Unit 7', 'ford-expedition-max', S::Available],
            ['Unit 9', 'ford-transit-passenger-xl', S::Maintenance], ['Unit 21', 'titan-6-ev-golf-car', S::Rented],
            ['Unit 14', 'toyota-camry', S::Cleaning], ['Unit 5', 'ford-mustang', S::Rented],
            ['Unit 16', 'jeep-wrangler', S::Available], ['Unit 18', 'mercedes-benz-c-class', S::Available],
            ['Unit 20', 'ford-transit-cargo', S::Available], ['Boat 1', 'bentley-grand-tourer', S::Available],
        ];
        foreach ($cars as [$unit, $slug, $status]) {
            $class = VehicleClass::where('slug', $slug)->firstOrFail();
            $car = Vehicle::create([
                'vehicle_class_id' => $class->id, 'unit_number' => $unit, 'plate' => 'SAMPLE'.preg_replace('/\D/', '', $unit),
                'make' => $class->make, 'model' => str($class->name)->after(' ')->toString(), 'status' => $status,
                'fuel_type' => $class->fuel_type, 'odometer' => 12480,
            ]);
            if ($unit === 'Unit 9') {
                $car->blocks()->create(['reason' => 'Oil change', 'starts_at' => now()->addDays(2)->setTime(14, 0), 'ends_at' => now()->addDays(2)->setTime(20, 0)]);
                $car->costs()->create(['type' => VehicleCostType::Service, 'amount_cents' => 8900, 'incurred_on' => now()->subMonth(), 'vendor' => 'Sample Auto Care']);
            }
        }

        $units = [
            'child-seat' => [['Seat #1', 'Rear-facing', U::Available, '2031-03-01'], ['Seat #2', 'Forward-facing', U::Available, '2030-01-01'], ['Seat #3', 'Booster', U::Cleaning, '2032-08-01'], ['Seat #4', 'Rear-facing', U::Available, '2031-03-01'], ['Seat #5', 'Forward-facing', U::Damaged, '2030-01-01'], ['Seat #6', 'Booster', U::Retired, '2025-01-01']],
            'beach-chairs' => array_map(fn ($n) => ["Chair #{$n}", null, U::Available, null], range(1, 6)),
            'cooler' => array_map(fn ($n) => ["Cooler #{$n}", null, U::Available, null], range(1, 4)),
            'umbrella' => array_map(fn ($n) => ["Umbrella #{$n}", null, U::Available, null], range(1, 5)),
        ];
        foreach ($units as $slug => $list) {
            $addon = Addon::where('slug', $slug)->firstOrFail();
            foreach ($list as [$label, $kind, $status, $expires]) {
                $addon->units()->create(['label' => $label, 'kind' => $kind, 'status' => $status, 'expires_on' => $expires]);
            }
        }
    }
}
