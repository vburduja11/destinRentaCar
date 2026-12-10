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
        return array_values($this->steps($reservation));
    }

    /**
     * The same, keyed by what fixes it: paid, driver, license:{id}, agreement, deposit.
     *
     * @return array<string, string>
     */
    public function steps(Reservation $reservation): array
    {
        $missing = [];

        $owed = $reservation->balanceCents();
        if ($reservation->status === ReservationStatus::PendingPayment || $owed > 0) {
            $missing['paid'] = 'Not paid in full ('.Money::format(max(0, $owed)).' still owed)';
        }

        $drivers = $reservation->drivers()->get();
        if ($drivers->isEmpty()) {
            $missing['driver'] = 'No driver with an approved license yet';
        }
        $blocked = $this->policy->get('drivers.unapproved_at_pickup') === 'block_pickup';
        foreach ($drivers->reject(fn (Driver $d) => $d->status === DriverStatus::Approved) as $driver) {
            $missing['license:'.$driver->id] = $blocked
                ? "License not approved for {$driver->name} (no pickup until approved)"
                : "License not approved for {$driver->name} (check it now in Driver approval)";
        }

        $agreement = $reservation->agreements()->where('status', '!=', AgreementStatus::Voided)->first();
        if ($agreement?->status !== AgreementStatus::Signed) {
            $missing['agreement'] = 'Agreement not signed yet';
        }

        if ($this->planner->placedAtPickup($reservation)
            && ! $reservation->deposits()->where('status', DepositStatus::Held)->exists()) {
            $missing['deposit'] = $this->planner->amountFor($reservation) === null
                ? 'Deposit hold not placed yet (set the deposit amount in rule 4 first)'
                : 'Deposit hold not placed yet';
        }

        return $missing;
    }
}
