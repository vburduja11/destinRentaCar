<?php

namespace App\Domain\Delivery;

use App\Models\Location;

/** Where a trip starts or ends: one of our places (office, airports) or a customer's address by ZIP. */
final class Place
{
    private function __construct(
        public readonly ?Location $location,
        public readonly ?string $zip,
        public readonly ?string $address,
    ) {}

    public static function location(Location $location): self
    {
        return new self($location, null, null);
    }

    public static function address(string $zip, ?string $address = null): self
    {
        return new self(null, substr(trim($zip), 0, 5), $address); // ZIP+4 is priced by its 5-digit ZIP
    }

    /** Rule 15 "Places offered" code: office, vps, ecp, dts or custom. */
    public function code(): string
    {
        return $this->location !== null ? (string) $this->location->code : 'custom';
    }

    public function isOffice(): bool
    {
        return $this->location?->type === LocationType::Office;
    }

    public function label(): string
    {
        return $this->location !== null ? $this->location->name : trim(($this->address ? $this->address.', ' : '').'ZIP '.$this->zip);
    }

    /** @return array{location_id: int|null, zip: string|null, address: string|null} */
    public function toArray(): array
    {
        return ['location_id' => $this->location?->id, 'zip' => $this->zip, 'address' => $this->address];
    }

    /** @param array{location_id?: int|null, zip?: string|null, address?: string|null} $data */
    public static function fromArray(array $data): self
    {
        return ($data['location_id'] ?? null) !== null
            ? self::location(Location::findOrFail($data['location_id']))
            : self::address((string) ($data['zip'] ?? ''), $data['address'] ?? null);
    }
}
