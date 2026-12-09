<?php

namespace Database\Seeders;

use App\Domain\Delivery\LocationFeeType;
use App\Domain\Delivery\LocationType;
use App\Domain\Fleet\VehicleCategory as C;
use App\Models\Addon;
use App\Models\Location;
use App\Models\VehicleClass;
use Illuminate\Database\Seeder;

/**
 * The Destin catalog: the ten products on destinrentacar.com (read Dec 9), including the pontoon boat.
 * Rates per day, seats, doors, fuel and descriptions come from the live site. Three site descriptions
 * describe the wrong vehicle (Jeep "bike", golf car "SUV", pontoon "on the road"), so they stay empty.
 * Deposits, weekly rates and extra prices stay empty until the owner gives them.
 * Never overwrites what staff have changed.
 */
class FleetCatalogSeeder extends Seeder
{
    /** name, make, category, rate per day in cents, photo, "or Similar", seats, doors, fuel */
    private const CLASSES = [
        ['Toyota Camry', 'Toyota', C::Sedan, 7900, 'toyota-camry', true, 4, 5, 'Gas'],
        ['Ford Mustang', 'Ford', C::Sport, 8900, 'ford-mustang', true, 4, 3, 'Gas'],
        ['Chrysler Pacifica', 'Chrysler', C::Minivan, 8900, 'chrysler-pacifica', true, 7, 5, 'Gas'],
        ['Ford Expedition Max', 'Ford', C::Suv, 9900, 'ford-expedition-max', true, 5, 5, 'Gas'],
        ['Jeep Wrangler', 'Jeep', C::Suv, 9900, 'jeep-wrangler', true, 4, 5, 'Gas'],
        ['Ford Transit Cargo', 'Ford', C::CargoVan, 9900, 'ford-transit-cargo', true, 3, 4, 'Gas'],
        ['Ford Transit Passenger XL', 'Ford', C::PassengerVan, 12900, 'ford-transit-passenger-xl', true, 12, 5, 'Gas'],
        ['Titan 6 EV golf car', null, C::GolfCar, 13900, 'titan-6-ev', false, 6, null, 'Electric'],
        ['Mercedes-Benz C-Class', 'Mercedes-Benz', C::Sedan, 14900, 'mercedes-benz-c-class', true, 5, 5, 'Gas'],
        ['Bentley Grand Tourer', 'Bentley', C::PontoonBoat, 49900, 'bentley-grand-tourer', true, 11, null, 'Gas'],
    ];

    /** Word for word from destinrentacar.com. */
    private const DESCRIPTIONS = [
        'toyota-camry' => 'The Toyota Camry is a reliable and stylish midsize sedan known for its smooth performance, fuel efficiency, and advanced safety features. With a spacious interior, modern technology, and a reputation for longevity, it’s the perfect choice for daily commutes and long road trips alike. Combining comfort with practicality, the Camry remains one of the best-selling sedans worldwide.',
        'ford-mustang' => 'The Ford Mustang is an iconic American muscle car that combines power, style, and exhilarating performance. With its aggressive design, high-performance engine options, and cutting-edge technology, it delivers an unforgettable driving experience. Whether on the track or the open road, the Mustang stands as a symbol of speed and freedom.',
        'chrysler-pacifica' => 'The Chrysler Pacifica is a versatile and stylish minivan designed for modern families. With a spacious interior, advanced technology, and a smooth, fuel-efficient ride, it offers both comfort and practicality. Whether for daily commutes or long road trips, the Pacifica delivers reliability, convenience, and top-tier safety features.',
        'ford-expedition-max' => 'The Ford Expedition Max is a full-size SUV built for power, space, and adventure. With a bold design, advanced technology, and a spacious interior, it offers the perfect blend of comfort and capability. Whether tackling tough terrains or cruising on the highway, the Expedition delivers a smooth and commanding ride.',
        'ford-transit-cargo' => 'The Ford Transit is a robust and versatile cargo van designed for efficient and secure transportation. With a spacious cargo area and modern driver-assistance technologies, it ensures maximum comfort and productivity. Its efficient engine delivers low fuel consumption, making it ideal for businesses and daily deliveries.',
        'ford-transit-passenger-xl' => 'The Ford Transit Passenger XL is a full-size van designed to transport large groups comfortably and efficiently. With spacious seating for up to 15 passengers, advanced safety features, and modern technology, it ensures a smooth and reliable ride. Whether for business, shuttle services, or family trips, the Transit Passenger XL delivers versatility and comfort.',
        'mercedes-benz-c-class' => 'The Mercedes-Benz C-Class is a luxury sedan that blends elegance, performance, and cutting-edge technology. With a refined interior, powerful engine options, and advanced driver-assistance features, it delivers a premium driving experience. Whether for city cruising or highway travel, the C-Class offers comfort, style, and dynamic handling.',
    ];

    public function run(): void
    {
        foreach (self::CLASSES as $i => [$name, $make, $category, $rate, $photo, $similar, $seats, $doors, $fuel]) {
            $slug = str($name)->slug()->toString();
            VehicleClass::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'make' => $make,
                'category' => $category,
                'or_similar' => $similar,
                'daily_rate_cents' => $rate,
                'seats' => $seats,
                'doors' => $doors,
                'fuel_type' => $fuel,
                'description' => self::DESCRIPTIONS[$slug] ?? null,
                'image_path' => "images/fleet/{$photo}.webp",
                'sort' => $i + 1,
            ]);
        }

        $places = [
            ['office', LocationType::Office, 'Our office', LocationFeeType::Free, ['address_line1' => '80 Seascape Dr', 'city' => 'Miramar Beach', 'zip' => '32550']],
            ['vps', LocationType::Airport, 'VPS · Destin–Fort Walton Beach Airport', LocationFeeType::Flat, []],
            ['ecp', LocationType::Airport, 'ECP · Northwest Florida Beaches International Airport', LocationFeeType::Flat, []],
            ['dts', LocationType::Airport, 'DTS · Destin Executive Airport', LocationFeeType::Flat, []],
        ];
        foreach ($places as $i => [$code, $type, $name, $fee, $address]) {
            Location::firstOrCreate(['code' => $code], ['type' => $type, 'name' => $name, 'fee_type' => $fee, 'sort' => $i + 1] + $address);
        }

        foreach ([['Child seat', 'child-seat'], ['Beach chairs', 'beach-chair'], ['Cooler', 'cooler'], ['Umbrella', 'umbrella']] as $i => [$name, $icon]) {
            Addon::firstOrCreate(['slug' => str($name)->slug()->toString()], ['name' => $name, 'icon' => $icon, 'sort' => $i + 1]);
        }
    }
}
