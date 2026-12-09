<?php

namespace App\Domain\Reservations;

use App\Domain\Settings\Policy;
use App\Models\Addon;
use Illuminate\Validation\ValidationException;

/** The business rules a trip must meet before it can be priced and held (rules 15, 16, 17, 20). */
class TripRules
{
    public function __construct(private Policy $policy, private BusinessCalendar $calendar) {}

    /** @throws ValidationException */
    public function check(TripRequest $trip): void
    {
        $errors = [];

        if ($trip->pickupAt->isPast()) {
            $errors['pickup_at'][] = 'Pick a pickup time that is still ahead.';
        }
        if (! $trip->returnAt->greaterThan($trip->pickupAt)) {
            $errors['return_at'][] = 'The return must be after the pickup.';
        } else {
            $days = $trip->days();
            $min = $this->policy->get('trip.min_days');
            $max = $this->policy->get('trip.max_days');
            if (is_int($min) && $days < $min) {
                $errors['return_at'][] = "The shortest rental is {$min} ".str('day')->plural($min).'.';
            }
            if (is_int($max) && $days > $max) {
                $errors['return_at'][] = "The longest rental is {$max} ".str('day')->plural($max).'.';
            }
        }

        $offered = $this->policy->get('delivery.places');
        foreach (['pickup_place' => $trip->pickupPlace, 'return_place' => $trip->returnPlace] as $key => $place) {
            $inactive = $place->location !== null && ! $place->location->is_active;
            if ($inactive || (is_array($offered) && ! in_array($place->code(), $offered, true))) {
                $errors[$key][] = "{$place->label()} is not offered.";
            }
        }

        $notice = $this->policy->get('delivery.notice_hours');
        if (! $trip->pickupPlace->isOffice() && is_int($notice) && $notice > 0 && $trip->pickupAt->lessThan(now()->addHours($notice))) {
            $errors['pickup_at'][] = "Deliveries need {$notice} hours' notice.";
        }

        if (! $this->calendar->isOpenAt($trip->pickupAt)) {
            $errors['pickup_at'][] = 'We are closed at that pickup time.';
        }
        if (! $this->calendar->isOpenAt($trip->returnAt)
            && ! in_array($this->policy->get('trip.after_hours_returns'), ['allowed', 'allowed_with_fee'], true)) {
            $errors['return_at'][] = 'We are closed at that return time.';
        }

        $maxDrivers = $this->policy->get('drivers.max_additional_drivers');
        if ($trip->additionalDrivers > 0 && is_int($maxDrivers) && $trip->additionalDrivers > $maxDrivers) {
            $errors['additional_drivers'][] = "Up to {$maxDrivers} additional ".str('driver')->plural($maxDrivers).'.';
        }

        foreach (Addon::query()->whereIn('id', array_keys($trip->addons))->get() as $addon) {
            $qty = $trip->addons[$addon->id];
            if (! $addon->is_active) {
                $errors['addons'][] = "{$addon->name} is not available.";
            } elseif ($addon->max_per_reservation !== null && $qty > $addon->max_per_reservation) {
                $errors['addons'][] = "Up to {$addon->max_per_reservation} × {$addon->name} per booking.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
