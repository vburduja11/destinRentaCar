<?php

namespace App\Domain\Reservations;

use App\Domain\Extras\AddonUnitStatus;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Settings\Policy;
use App\Models\Addon;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\ReservationHold;
use App\Models\ReservationHoldAddon;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use App\Models\VehicleClass;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * How many cars of a class (or units of an extra) are free for a trip. Bookings are pooled per class,
 * so the answer is "cars that can rent" minus the busiest moment in the trip window, counting bookings,
 * live checkout holds and blocked dates. Every booking and hold keeps the rule 18 turnaround buffer after it.
 */
class AvailabilityService
{
    public function __construct(private Policy $policy) {}

    /** $ignoreReservationId: a booking being changed does not compete with itself. */
    public function availableUnits(VehicleClass $class, DateTimeInterface $from, DateTimeInterface $to, ?int $ignoreHoldId = null, ?int $ignoreReservationId = null): int
    {
        [$winStart, $winEnd] = $this->window($from, $to);
        $buffer = $this->bufferMinutes();

        $vehicleIds = Vehicle::query()->where('vehicle_class_id', $class->id)
            ->whereNotIn('status', [VehicleStatus::Retired->value, VehicleStatus::OutOfService->value])
            ->pluck('id');

        // A booking takes a car of the class of the car it has (a similar car given from another class counts
        // there), or of its booked class while no car is assigned yet.
        $classCars = Vehicle::query()->where('vehicle_class_id', $class->id)->pluck('id');
        $intervals = [];
        $reservations = Reservation::query()->holdingInventory()
            ->where(fn ($q) => $q->whereIn('vehicle_id', $classCars)->orWhere(fn ($q) => $q->where('vehicle_class_id', $class->id)
                ->where(fn ($q) => $q->whereNull('vehicle_id')->orWhereNotIn('vehicle_id', Vehicle::query()->select('id')))))
            ->when($ignoreReservationId, fn ($q) => $q->whereKeyNot($ignoreReservationId))
            ->where('pickup_at', '<', $winEnd)->where('return_at', '>', $winStart->subMinutes($buffer))
            ->get(['pickup_at', 'return_at']);
        foreach ($reservations as $r) {
            $intervals[] = [$r->pickup_at->toImmutable(), $r->return_at->toImmutable()->addMinutes($buffer), 1];
        }

        $holds = ReservationHold::query()->active()->where('vehicle_class_id', $class->id)
            ->when($ignoreHoldId, fn ($q) => $q->whereKeyNot($ignoreHoldId))
            ->where('pickup_at', '<', $winEnd)->where('return_at', '>', $winStart->subMinutes($buffer))
            ->get(['pickup_at', 'return_at']);
        foreach ($holds as $h) {
            $intervals[] = [$h->pickup_at->toImmutable(), $h->return_at->toImmutable()->addMinutes($buffer), 1];
        }

        $blocks = VehicleBlock::query()->whereIn('vehicle_id', $vehicleIds)
            ->where('starts_at', '<', $winEnd)->where('ends_at', '>', $winStart)
            ->get(['starts_at', 'ends_at']);
        foreach ($blocks as $b) {
            $intervals[] = [$b->starts_at->toImmutable(), $b->ends_at->toImmutable(), 1];
        }

        return max(0, $vehicleIds->count() - $this->peak($intervals, $winStart, $winEnd));
    }

    /** Free units of an extra, or null when the extra is not counted (no stock). */
    public function availableAddonUnits(Addon $addon, DateTimeInterface $from, DateTimeInterface $to, ?int $ignoreHoldId = null, ?int $ignoreReservationId = null): ?int
    {
        if (! $addon->tracks_units) {
            return null;
        }
        [$winStart, $winEnd] = $this->window($from, $to);
        $buffer = $this->bufferMinutes();

        $stock = $addon->units()->whereIn('status', [AddonUnitStatus::Available->value, AddonUnitStatus::Cleaning->value])->count();

        $intervals = [];
        $booked = ReservationAddon::query()->where('addon_id', $addon->id)
            ->when($ignoreReservationId, fn ($q) => $q->where('reservation_id', '!=', $ignoreReservationId))
            ->whereHas('reservation', fn ($q) => $q->holdingInventory()
                ->where('pickup_at', '<', $winEnd)->where('return_at', '>', $winStart->subMinutes($buffer)))
            ->with('reservation:id,pickup_at,return_at')->get();
        foreach ($booked as $line) {
            $intervals[] = [$line->reservation->pickup_at->toImmutable(), $line->reservation->return_at->toImmutable()->addMinutes($buffer), $line->quantity];
        }

        $held = ReservationHoldAddon::query()->where('addon_id', $addon->id)
            ->whereHas('hold', fn ($q) => $q->active()->when($ignoreHoldId, fn ($h) => $h->whereKeyNot($ignoreHoldId))
                ->where('pickup_at', '<', $winEnd)->where('return_at', '>', $winStart->subMinutes($buffer)))
            ->with('hold:id,pickup_at,return_at')->get();
        foreach ($held as $line) {
            $intervals[] = [$line->hold->pickup_at->toImmutable(), $line->hold->return_at->toImmutable()->addMinutes($buffer), $line->quantity];
        }

        return max(0, $stock - $this->peak($intervals, $winStart, $winEnd));
    }

    /** Is there a car, and enough of every counted extra, for the whole trip? */
    public function fits(TripRequest $trip, ?int $ignoreHoldId = null, ?int $ignoreReservationId = null): bool
    {
        if ($this->availableUnits($trip->class, $trip->pickupAt, $trip->returnAt, $ignoreHoldId, $ignoreReservationId) < 1) {
            return false;
        }
        foreach (Addon::query()->whereIn('id', array_keys($trip->addons))->get() as $addon) {
            $free = $this->availableAddonUnits($addon, $trip->pickupAt, $trip->returnAt, $ignoreHoldId, $ignoreReservationId);
            if ($free !== null && $free < $trip->addons[$addon->id]) {
                return false;
            }
        }

        return true;
    }

    /**
     * The trip plus its own turnaround buffer, so the next pickup also gets a clean car.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return [CarbonImmutable::instance($from), CarbonImmutable::instance($to)->addMinutes($this->bufferMinutes())];
    }

    private function bufferMinutes(): int
    {
        $minutes = $this->policy->get('trip.turnaround_minutes');

        return is_int($minutes) ? max(0, $minutes) : 0;
    }

    /**
     * Highest total in use at any moment inside the window. Touching intervals do not overlap.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: int}>  $intervals
     */
    private function peak(array $intervals, CarbonImmutable $winStart, CarbonImmutable $winEnd): int
    {
        $events = [];
        foreach ($intervals as [$start, $end, $qty]) {
            $s = max($start->getTimestamp(), $winStart->getTimestamp());
            $e = min($end->getTimestamp(), $winEnd->getTimestamp());
            if ($s < $e) {
                $events[] = [$s, 1, $qty];
                $events[] = [$e, 0, -$qty]; // ends sort before starts at the same moment
            }
        }
        usort($events, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $now = 0;
        $peak = 0;
        foreach ($events as [, , $delta]) {
            $now += $delta;
            $peak = max($peak, $now);
        }

        return $peak;
    }
}
