<?php

namespace App\Domain\Reports;

use App\Domain\Deposits\RefundStatus;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Figma A13 Reports and Vehicle performance. Revenue is money in (card payments, kept deposits, after-return
 * charges) minus refunds, by the day it moved; a deposit hold is not revenue. Bookings count by the day they
 * were made, cancelled ones left out. Utilisation is rented car-days over the fleet's car-days.
 */
final class Reports
{
    public const SOURCES = ['web' => 'Online', 'phone' => 'Phone', 'walk_in' => 'Walk-in'];

    private const RENTED = [ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed];

    /** @return array{revenue: int, bookings: int, average_days: float|null, utilisation: int|null, by_source: array<string, int>} */
    public function summary(ReportPeriod $p): array
    {
        $bookings = $this->bookings($p);
        $count = (clone $bookings)->count();
        $avg = $count > 0 ? round((float) (clone $bookings)->avg('days'), 1) : null;
        $by = (clone $bookings)->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source');

        return [
            'revenue' => $this->revenue($p->from(), $p->to()),
            'bookings' => $count,
            'average_days' => $avg,
            'utilisation' => $this->utilisation($p),
            'by_source' => collect(self::SOURCES)->map(fn ($l, $k) => (int) ($by[$k] ?? 0))->all(),
        ];
    }

    /** @return list<array{label: string, cents: int}> */
    public function revenueByMonth(ReportPeriod $p): array
    {
        $months = [];
        $last = $p->localTo->copy()->subDay();
        $multiYear = $p->localFrom->year !== $last->year;
        for ($m = $p->localFrom->copy()->startOfMonth(); $m->lte($last); $m->addMonthNoOverflow()) {
            $from = $m->copy()->max($p->localFrom);
            $to = $m->copy()->addMonthNoOverflow()->min($p->localTo);
            $months[] = ['label' => $m->format($multiYear ? 'M y' : 'M'), 'cents' => $this->revenue($from->copy()->utc(), $to->copy()->utc())];
        }

        return $months;
    }

    /** @return list<array{id: int, unit: string, car: string, status: string, bookings: int, days: int, revenue: int, costs: int, net: int, per_day: int|null}> */
    public function vehicles(ReportPeriod $p): array
    {
        $rows = [];
        $vehicles = Vehicle::query()->with('vehicleClass')->where(fn (Builder $q) => $q->whereNot('status', VehicleStatus::Retired)
            ->orWhereHas('reservations', fn (Builder $r) => $r->whereBetween('pickup_at', [$p->from(), $p->to()])))->get();
        foreach ($vehicles as $v) {
            $trips = Reservation::query()->where('vehicle_id', $v->id)->whereIn('status', self::RENTED)->where('pickup_at', '>=', $p->from())->where('pickup_at', '<', $p->to());
            $ids = Reservation::query()->where('vehicle_id', $v->id)->pluck('id')->all();
            $revenue = $ids === [] ? 0 : $this->revenue($p->from(), $p->to(), $ids);
            $costs = (int) VehicleCost::query()->where('vehicle_id', $v->id)
                ->whereBetween('incurred_on', [$p->localFrom->toDateString(), $p->localTo->copy()->subDay()->toDateString()])->sum('amount_cents');
            $days = (int) (clone $trips)->sum('days');
            $rows[] = [
                'id' => $v->id, 'unit' => $v->unit_number, 'car' => $v->vehicleClass->displayName(), 'status' => $v->status->label(),
                'bookings' => (clone $trips)->count(), 'days' => $days, 'revenue' => $revenue, 'costs' => $costs, 'net' => $revenue - $costs,
                'per_day' => $days > 0 ? intdiv($revenue - $costs, $days) : null,
            ];
        }
        usort($rows, fn ($a, $b) => $b['net'] <=> $a['net']);

        return $rows;
    }

    /** Bookings made in the period, one CSV row each. Cells that could run as a spreadsheet formula are quoted. */
    public function csv(ReportPeriod $p): \Generator
    {
        yield ['Booking', 'Created', 'Source', 'Status', 'Customer', 'Car', 'Pickup', 'Return', 'Days', 'Total', 'Paid', 'Refunded'];
        $query = Reservation::query()->with(['customer', 'vehicleClass'])
            ->where('created_at', '>=', $p->from())->where('created_at', '<', $p->to())->orderBy('created_at');
        foreach ($query->lazyById(200) as $r) {
            $paid = (int) $r->payments()->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')->sum('amount_cents');
            $refunded = (int) Refund::query()->where('reservation_id', $r->id)->where('status', RefundStatus::Succeeded)->sum('amount_cents');
            yield array_map(self::safe(...), [
                (string) $r->number, LocalTime::format($r->created_at, 'Y-m-d H:i'), self::SOURCES[$r->source] ?? $r->source, $r->status->label(),
                (string) $r->customer?->name, $r->vehicleClass->displayName(), LocalTime::format($r->pickup_at, 'Y-m-d H:i'),
                LocalTime::format($r->return_at, 'Y-m-d H:i'), (string) $r->days, self::dollars($r->total_cents), self::dollars($paid), self::dollars($refunded),
            ]);
        }
    }

    /** @param  list<int>|null  $reservationIds */
    public function revenue(Carbon $from, Carbon $to, ?array $reservationIds = null): int
    {
        $in = Payment::query()->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to);
        $out = Refund::query()->where('status', RefundStatus::Succeeded)->where('refunded_at', '>=', $from)->where('refunded_at', '<', $to);
        if ($reservationIds !== null) {
            $in->whereIn('reservation_id', $reservationIds);
            $out->whereIn('reservation_id', $reservationIds);
        }

        return (int) $in->sum('amount_cents') - (int) $out->sum('amount_cents');
    }

    /** @return Builder<Reservation> */
    private function bookings(ReportPeriod $p): Builder
    {
        return Reservation::query()->whereNot('status', ReservationStatus::Cancelled)
            ->where('created_at', '>=', $p->from())->where('created_at', '<', $p->to());
    }

    private function utilisation(ReportPeriod $p): ?int
    {
        $fleet = Vehicle::query()->whereNot('status', VehicleStatus::Retired)->count();
        if ($fleet === 0) {
            return null;
        }
        $seconds = 0;
        Reservation::query()->whereNotNull('vehicle_id')->whereIn('status', self::RENTED)
            ->where('pickup_at', '<', $p->to())->where('return_at', '>', $p->from())
            ->each(function (Reservation $r) use ($p, &$seconds) {
                $seconds += max(0, $r->pickup_at->max($p->from())->diffInSeconds($r->return_at->min($p->to())));
            });

        return (int) round(100 * $seconds / ($fleet * $p->days() * 86400));
    }

    private static function dollars(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private static function safe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
