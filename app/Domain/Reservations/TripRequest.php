<?php

namespace App\Domain\Reservations;

use App\Domain\Delivery\Place;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;

/** What a customer (or staff on the phone) asks for. Times are UTC. */
final class TripRequest
{
    /** @param array<int, int> $addons addon id => quantity */
    public function __construct(
        public readonly VehicleClass $class,
        public readonly CarbonImmutable $pickupAt,
        public readonly CarbonImmutable $returnAt,
        public readonly Place $pickupPlace,
        public readonly Place $returnPlace,
        public readonly array $addons = [],
        public readonly int $additionalDrivers = 0,
        public readonly bool $under25 = false,
    ) {}

    /**
     * Times as the customer types them, in Central Time.
     *
     * @param  array<int, int>  $addons
     */
    public static function fromLocal(VehicleClass $class, string $pickup, string $return, Place $pickupPlace, Place $returnPlace, array $addons = [], int $additionalDrivers = 0, bool $under25 = false): self
    {
        return new self(
            $class,
            CarbonImmutable::instance(LocalTime::toUtc($pickup)),
            CarbonImmutable::instance(LocalTime::toUtc($return)),
            $pickupPlace,
            $returnPlace,
            array_filter($addons, fn (int $qty) => $qty > 0),
            $additionalDrivers,
            $under25,
        );
    }

    public function days(): int
    {
        return RentalDays::between($this->pickupAt, $this->returnAt);
    }

    /** @return array<string, mixed> enough to rebuild the trip from a hold */
    public function toArray(): array
    {
        return [
            'pickup_place' => $this->pickupPlace->toArray(),
            'return_place' => $this->returnPlace->toArray(),
            'addons' => $this->addons,
            'additional_drivers' => $this->additionalDrivers,
            'under_25' => $this->under25,
        ];
    }
}
