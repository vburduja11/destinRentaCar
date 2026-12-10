<?php

namespace App\Domain\Reservations;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Payments\PaymentStatus;
use App\Models\Agreement;
use App\Models\BookingChange;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Today at the desk (Figma A01 Dashboard, A02 Counter): pickups and returns for the local day in
 * Central Time, the next one up, and what needs someone.
 */
final class TodayBoard
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} today in UTC */
    public function day(): array
    {
        $start = LocalTime::now()->startOfDay();

        return [CarbonImmutable::instance(LocalTime::toUtc($start->toDateTimeString())), CarbonImmutable::instance(LocalTime::toUtc($start->addDay()->toDateTimeString()))];
    }

    /** @return Collection<int, Reservation> bookings to hand over today (paid or not), by time */
    public function pickups(): Collection
    {
        [$from, $to] = $this->day();

        return Reservation::query()->with(['customer', 'vehicleClass', 'vehicle', 'pickupLocation'])
            ->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed])
            ->whereBetween('pickup_at', [$from, $to])->orderBy('pickup_at')->get();
    }

    /** @return Collection<int, Reservation> cars due back today, and any that are late */
    public function returns(): Collection
    {
        [, $to] = $this->day();

        return Reservation::query()->with(['customer', 'vehicleClass', 'vehicle', 'returnLocation'])
            ->where('status', ReservationStatus::CheckedOut)->where('return_at', '<', $to)->orderBy('return_at')->get();
    }

    /**
     * "Day done" (D7 signature moment): at least one return was checked in today and no car due back today
     * (or late) is still out.
     */
    public function dayDone(): bool
    {
        [$from, $to] = $this->day();
        $checkedIn = Inspection::query()->where('kind', InspectionKind::Return)->where('status', InspectionStatus::Completed)
            ->whereBetween('completed_at', [$from, $to])->exists();

        return $checkedIn && $this->returns()->isEmpty();
    }

    public function outNow(): int
    {
        return Reservation::query()->where('status', ReservationStatus::CheckedOut)->count();
    }

    /** The next pickup still to do today (one up to an hour late still counts). */
    public function nextUp(): ?Reservation
    {
        return $this->pickups()->first(fn (Reservation $r) => $r->pickup_at->greaterThan(now()->subHour()));
    }

    /**
     * Today's schedule: every handover in time order.
     *
     * @return list<array{at: Carbon, kind: string, reservation: Reservation}> kind: pickup, delivery, return, collection
     */
    public function schedule(): array
    {
        [$from, $to] = $this->day();
        $rows = [];
        foreach ($this->pickups() as $r) {
            $rows[] = ['at' => $r->pickup_at, 'kind' => $r->pickup_address !== null ? 'delivery' : 'pickup', 'reservation' => $r];
        }
        foreach ($this->returns() as $r) {
            if ($r->return_at->greaterThanOrEqualTo($from)) {
                $rows[] = ['at' => $r->return_at, 'kind' => $r->return_address !== null ? 'collection' : 'return', 'reservation' => $r];
            }
        }
        usort($rows, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        return $rows;
    }

    /**
     * "Needs you": each queue and how many are in it.
     *
     * @return array<string, int>
     */
    public function needs(): array
    {
        return [
            'licenses' => Driver::query()->whereIn('status', [DriverStatus::Pending])->count(),
            'awaiting_payment' => Reservation::query()->where('status', ReservationStatus::PendingPayment)->count(),
            'change_requests' => BookingChange::query()->where('status', ChangeStatus::Requested)->count(),
            'deposits_expiring' => Deposit::query()->where('status', DepositStatus::Held)->where('expires_at', '<=', now()->addHours(48))->count(),
            'failed_payments' => Payment::query()->where('status', PaymentStatus::Failed)->whereNotNull('reservation_id')->count(),
            'unsigned' => Agreement::query()->where('status', AgreementStatus::Waiting)
                ->whereHas('reservation', fn ($q) => $q->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])->where('pickup_at', '<=', now()->addDay()))->count(),
            'overdue' => Reservation::query()->where('status', ReservationStatus::CheckedOut)->where('return_at', '<', now())->count(),
            'inspections' => Inspection::query()->where('status', InspectionStatus::InProgress)->count(),
        ];
    }
}
