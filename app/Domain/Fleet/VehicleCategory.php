<?php

namespace App\Domain\Fleet;

/** Fleet filter chips (Figma A09), plus Cargo vans and Pontoon boats from destinrentacar.com. */
enum VehicleCategory: string
{
    case Suv = 'suv';
    case Minivan = 'minivan';
    case Sport = 'sport';
    case Sedan = 'sedan';
    case PassengerVan = 'passenger_van';
    case CargoVan = 'cargo_van';
    case GolfCar = 'golf_car';
    case PontoonBoat = 'pontoon_boat';

    /** Plural, as on the chips. */
    public function label(): string
    {
        return match ($this) {
            self::Suv => 'SUVs',
            self::Minivan => 'Minivans',
            self::Sport => 'Sport cars',
            self::Sedan => 'Sedans',
            self::PassengerVan => 'Passenger vans',
            self::CargoVan => 'Cargo vans',
            self::GolfCar => 'Golf cars',
            self::PontoonBoat => 'Pontoon boats',
        };
    }

    /** Singular, as on the card eyebrow ("SPORT CAR"). */
    public function singular(): string
    {
        return match ($this) {
            self::Suv => 'SUV',
            self::Minivan => 'Minivan',
            self::Sport => 'Sport car',
            self::Sedan => 'Sedan',
            self::PassengerVan => 'Passenger van',
            self::CargoVan => 'Cargo van',
            self::GolfCar => 'Golf car',
            self::PontoonBoat => 'Pontoon boat',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }

    /**
     * What may stand in for what (owner, Dec 10 "a similar car"): any car for a car; a golf car, a boat or a
     * cargo van only for its own kind.
     */
    public function kind(): string
    {
        return match ($this) {
            self::GolfCar => 'golf_car',
            self::PontoonBoat => 'boat',
            self::CargoVan => 'cargo_van',
            default => 'car',
        };
    }
}
