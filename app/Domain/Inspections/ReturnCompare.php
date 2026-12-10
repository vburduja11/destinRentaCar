<?php

namespace App\Domain\Inspections;

use App\Domain\Settings\Policy;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Pickup vs return (Figma A07b): miles driven against the allowance (rule 8), fuel down (rule 9),
 * cleaning (rule 12) and new damage. Prices come only from the rules or the repair cost staff typed in.
 */
final class ReturnCompare
{
    public function __construct(private readonly Policy $policy) {}

    public function for(Inspection $return): ReturnComparison
    {
        if ($return->kind !== InspectionKind::Return) {
            throw new InvalidArgumentException('Compare works on a return inspection.');
        }
        $pickup = $return->reservation->inspections()->where('kind', InspectionKind::Pickup)->where('status', InspectionStatus::Completed)->latest('id')->first()
            ?? throw new InvalidArgumentException('No finished pickup inspection to compare with.');

        $driven = max(0, (int) $return->odometer - (int) $pickup->odometer);
        $allowed = $this->allowance($return);
        $fuelBase = $this->policy->get('trip.fuel_rule') === 'full_to_full' ? Fuel::Full : ($pickup->fuel ?? Fuel::Full);
        $fuelDown = $return->fuel === null ? 0 : $fuelBase->quartersAbove($return->fuel);
        $cleaningWorse = InspectionChecklist::ratingRank($return->cleanliness) > InspectionChecklist::ratingRank($pickup->cleanliness);
        /** @var Collection<int, InspectionDamage> $newDamages */
        $newDamages = $return->damages()->whereNull('carried_from_id')->with('photos')->get();

        $charges = [];
        foreach ($newDamages as $damage) {
            $charges[] = new ChargeLine('damage-'.$damage->number, 'damage', 'New damage #'.$damage->number.' · '.mb_strtolower($damage->label()),
                $damage->cost_cents, $damage->cost_cents === null ? 'Enter the repair cost on the damage first.' : null);
        }
        foreach ($this->worseAreas($pickup, $return) as $key => $area) {
            $charges[] = new ChargeLine('condition-'.$key, 'damage', InspectionChecklist::AREAS[$key].' · '.mb_strtolower(InspectionChecklist::RATINGS[$area['rating']]),
                $area['cost_cents'], $area['cost_cents'] === null ? 'Enter the cost on the condition step first.' : null);
        }
        if ($fuelDown > 0) {
            $charges[] = $this->fuelLine($return, $fuelDown);
        }
        if ($allowed !== null && $driven > $allowed) {
            $over = $driven - $allowed;
            $rate = $this->policy->get('money.mileage_overage_cents');
            $charges[] = new ChargeLine('mileage', 'mileage', number_format($over).' miles over the allowance', is_int($rate) ? $over * $rate : null,
                is_int($rate) ? null : 'Set the extra-mile charge in rule 8 first.', $over);
        }
        if ($cleaningWorse) {
            $fee = $this->policy->get('money.cleaning_fee_cents');
            $charges[] = new ChargeLine('cleaning', 'cleaning', 'Cleaning', is_int($fee) ? $fee : null, is_int($fee) ? null : 'Set the cleaning fee in rule 12 first.');
        }

        $late = $this->lateLine($return);
        if ($late !== null) {
            $charges[] = $late;
        }

        return new ReturnComparison($pickup, $return, $driven, $allowed, $fuelDown, $cleaningWorse, $newDamages, $charges);
    }

    /**
     * Rule 11: once the car is back later than the booked return plus the grace minutes, every started hour
     * (or day) from the booked return time is charged. A self-service drop-off counts from when the renter
     * dropped the car off, not from when staff got to it.
     */
    private function lateLine(Inspection $return): ?ChargeLine
    {
        $reservation = $return->reservation;
        $backAt = CarbonImmutable::instance($reservation->dropped_off_at ?? $return->created_at);
        $dueAt = CarbonImmutable::instance($reservation->return_at);
        $grace = $this->policy->get('trip.late_return_grace_minutes');
        $lateMinutes = (int) ceil($dueAt->diffInMinutes($backAt, false));
        if ($lateMinutes <= (is_int($grace) ? $grace : 0)) {
            return null;
        }

        $perDay = $this->policy->get('money.late_return_fee_per') === 'day';
        $units = (int) ceil($lateMinutes / ($perDay ? 1440 : 60));
        $label = 'Late return · '.$units.' '.str($perDay ? 'day' : 'hour')->plural($units);
        $fee = $this->policy->get('money.late_return_fee_cents');

        return is_int($fee)
            ? new ChargeLine('late_return', 'late_return', $label, $units * $fee, quantity: $units)
            : new ChargeLine('late_return', 'late_return', $label, null, 'Set the late fee in rule 11 first.', $units);
    }

    private function allowance(Inspection $return): ?int
    {
        $miles = $this->policy->get('trip.mileage_allowance_miles');
        if (! is_int($miles)) {
            return null;
        }

        return $this->policy->get('trip.mileage_allowance_per') === 'trip' ? $miles : $miles * max(1, (int) $return->reservation->days);
    }

    private function fuelLine(Inspection $return, int $quarters): ChargeLine
    {
        $label = 'Refuel '.Fuel::from(min(4, $quarters))->label().' tank';
        $rate = $this->policy->get('money.refuel_charge_cents');
        $per = $this->policy->get('money.refuel_charge_per');
        if (! is_int($rate) || ! is_string($per)) {
            return new ChargeLine('fuel', 'fuel', $label, null, 'Set the refuel charge in rule 9 first.');
        }
        $tank = (float) ($return->vehicle->tank_gallons ?? 0);

        return match ($per) {
            'eighth' => new ChargeLine('fuel', 'fuel', $label, $quarters * 2 * $rate, quantity: $quarters * 2),
            'flat' => new ChargeLine('fuel', 'fuel', $label, $rate),
            'gallon' => $tank > 0
                ? new ChargeLine('fuel', 'fuel', $label, (int) round($tank * $quarters / 4 * $rate), quantity: (int) round($tank * $quarters / 4))
                : new ChargeLine('fuel', 'fuel', $label, null, 'Add the tank size to the car first.'),
            default => new ChargeLine('fuel', 'fuel', $label, null, 'Set the refuel charge in rule 9 first.'),
        };
    }

    /** @return array<string, array{rating: string, cost_cents: int|null, note: string|null}> */
    private function worseAreas(Inspection $pickup, Inspection $return): array
    {
        $before = $pickup->conditions ?? [];

        return array_filter($return->conditions ?? [], fn (array $area, string $key) => InspectionChecklist::ratingRank($area['rating']) > InspectionChecklist::ratingRank($before[$key]['rating'] ?? 'good'), ARRAY_FILTER_USE_BOTH);
    }
}
