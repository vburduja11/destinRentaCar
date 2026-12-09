<?php

namespace App\Domain\Reservations;

use App\Domain\Pricing\PriceQuote;
use App\Domain\Settings\Policy;
use App\Models\Addon;
use App\Models\ReservationHold;
use App\Models\VehicleClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a car aside while one customer checks out (spec: double-booking protection).
 * Every hold locks the class row (SELECT … FOR UPDATE), re-checks availability, then writes,
 * so two customers can never get the last car.
 */
class HoldManager
{
    public function __construct(
        private TripRules $rules,
        private PriceQuote $prices,
        private AvailabilityService $availability,
        private Policy $policy,
    ) {}

    /** @throws ValidationException */
    public function place(TripRequest $trip, ?string $sessionId = null, ?int $ignoreHoldId = null): ReservationHold
    {
        $this->rules->check($trip);

        $quote = $this->prices->for($trip);
        if (! $quote->isComplete()) {
            throw ValidationException::withMessages(['quote' => 'This trip can\'t be booked online yet. Please call us. Still to be priced: '.implode(', ', $quote->missing).'.']);
        }

        return DB::transaction(function () use ($trip, $sessionId, $ignoreHoldId, $quote) {
            VehicleClass::query()->whereKey($trip->class->id)->lockForUpdate()->firstOrFail();
            Addon::query()->whereIn('id', array_keys($trip->addons))->orderBy('id')->lockForUpdate()->get();

            $this->pauseForConcurrencyTest();

            if (! $this->availability->fits($trip, $ignoreHoldId)) {
                throw ValidationException::withMessages(['pickup_at' => 'Sorry, this car has just been taken for those dates. Try other dates or another car.']);
            }

            $minutes = $this->policy->get('booking.hold_minutes');
            $hold = ReservationHold::create([
                'token' => (string) Str::uuid(),
                'session_id' => $sessionId,
                'vehicle_class_id' => $trip->class->id,
                'pickup_at' => $trip->pickupAt,
                'return_at' => $trip->returnAt,
                'trip' => $trip->toArray() + ['quote' => $quote->toArray()],
                'total_cents' => $quote->totalCents,
                'expires_at' => now()->addMinutes(is_int($minutes) ? $minutes : 15),
            ]);
            foreach ($trip->addons as $addonId => $qty) {
                $hold->addons()->create(['addon_id' => $addonId, 'quantity' => $qty]);
            }

            return $hold;
        });
    }

    /**
     * Swap a checkout's hold for a changed trip without counting the old hold against it.
     *
     * @throws ValidationException
     */
    public function replace(ReservationHold $old, TripRequest $trip): ReservationHold
    {
        return DB::transaction(function () use ($old, $trip) {
            $new = $this->place($trip, $old->session_id, $old->id);
            $this->release($old);

            return $new;
        });
    }

    public function release(ReservationHold $hold): void
    {
        if ($hold->released_at === null && $hold->converted_at === null) {
            $hold->update(['released_at' => now()]);
        }
    }

    /** Marks every expired hold as released. Runs every minute (holds:release-expired). */
    public function releaseExpired(): int
    {
        return ReservationHold::query()->whereNull('released_at')->whereNull('converted_at')
            ->where('expires_at', '<=', now())->update(['released_at' => now()]);
    }

    /** Test hook: lets the concurrency test make two real processes overlap inside the lock. */
    private function pauseForConcurrencyTest(): void
    {
        $ms = (int) config('drc.hold_lock_delay_ms');
        if ($ms > 0 && app()->environment('testing')) {
            usleep($ms * 1000);
        }
    }
}
