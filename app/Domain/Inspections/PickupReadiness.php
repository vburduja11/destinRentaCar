<?php

namespace App\Domain\Inspections;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Deposits\DepositPlanner;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\Policy;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\Money;

/**
 * What must be true before the car leaves (QA BUG-02): paid in full, every driver's license approved
 * (rule 23 decides the wording), the agreement signed, and the deposit held when rule 5 places it at pickup.
 */
final class PickupReadiness
{
    public function __construct(private readonly Policy $policy, private readonly DepositPlanner $planner) {}

    /** @return list<string> what is still missing, in the order staff fix it; empty when the car can go */
    public function missing(Reservation $reservation): array
    {
        $missing = [];

        $owed = $reservation->balanceCents();
        if ($reservation->status === ReservationStatus::PendingPayment || $owed > 0) {
            $missing[] = 'Paid in full ('.Money::format(max(0, $owed)).' still owed)';
        }

        $drivers = $reservation->drivers()->get();
        if ($drivers->isEmpty()) {
            $missing[] = 'A driver with an approved license (no driver yet)';
        }
        $blocked = $this->policy->get('drivers.unapproved_at_pickup') === 'block_pickup';
        foreach ($drivers->reject(fn (Driver $d) => $d->status === DriverStatus::Approved) as $driver) {
            $missing[] = $blocked
                ? "License approved for {$driver->name} (no pickup until approved)"
                : "License approved for {$driver->name} (check it now in Driver approval)";
        }

        $agreement = $reservation->agreements()->where('status', '!=', AgreementStatus::Voided)->first();
        if ($agreement?->status !== AgreementStatus::Signed) {
            $missing[] = 'Agreement signed';
        }

        if ($this->planner->placedAtPickup($reservation)
            && ! $reservation->deposits()->where('status', DepositStatus::Held)->exists()) {
            $missing[] = $this->planner->amountFor($reservation) === null
                ? 'Deposit hold placed (set the deposit amount in rule 4 first)'
                : 'Deposit hold placed';
        }

        return $missing;
    }
}
