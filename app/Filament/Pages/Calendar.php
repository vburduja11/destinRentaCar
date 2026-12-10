<?php

namespace App\Filament\Pages;

use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Reservations\BookingStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Figma A06 "Calendar — week" (387:2545): one row per car. Drag a booking to another car (or pick it,
 * then "Move here", without dragging): we re-check the car is free first. Bookings with no car yet sit
 * in a row for their class.
 */
class Calendar extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-calendar';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Calendar';

    protected static ?string $slug = 'calendar';

    protected string $view = 'filament.calendar';

    public const VIEWS = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'];

    #[Url(as: 'view')]
    public string $span = 'week';

    #[Url]
    public string $from = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function mount(): void
    {
        $this->span = array_key_exists($this->span, self::VIEWS) ? $this->span : 'week';
        if ($this->from === '' || strtotime($this->from) === false) {
            $this->from = LocalTime::now()->subDays($this->span === 'day' ? 0 : 2)->format('Y-m-d');
        }
    }

    public function getSubheading(): string
    {
        return 'One row per car. Drag a booking to another car: we re-check it is free first.';
    }

    public function days(): int
    {
        return match ($this->span) {
            'day' => 1,
            'month' => 28,
            default => 7,
        };
    }

    public function setView(string $view): void
    {
        $this->span = array_key_exists($view, self::VIEWS) ? $view : 'week';
        $this->from = LocalTime::now()->subDays($this->span === 'day' ? 0 : 2)->format('Y-m-d');
    }

    public function shift(int $direction): void
    {
        $this->from = CarbonImmutable::parse($this->from)->addDays($direction * $this->days())->format('Y-m-d');
    }

    /** @return list<CarbonImmutable> local days shown */
    public function columns(): array
    {
        $start = CarbonImmutable::parse($this->from, LocalTime::zone());

        return array_map(fn (int $i) => $start->addDays($i), range(0, $this->days() - 1));
    }

    public function rangeLabel(): string
    {
        $cols = $this->columns();
        $first = $cols[0];
        $last = end($cols);

        return $this->days() === 1 ? $first->format('D, M j, Y')
            : ($first->month === $last->month ? $first->format('M j').' – '.$last->format('j, Y') : $first->format('M j').' – '.$last->format('M j, Y'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC */
    private function range(): array
    {
        $cols = $this->columns();

        return [CarbonImmutable::instance(LocalTime::toUtc($cols[0]->toDateTimeString())), CarbonImmutable::instance(LocalTime::toUtc(end($cols)->addDay()->toDateTimeString()))];
    }

    /** @return Collection<int, Vehicle> */
    public function vehicles(): Collection
    {
        return Vehicle::query()->with('vehicleClass')->where('status', '!=', VehicleStatus::Retired)
            ->join('vehicle_classes', 'vehicle_classes.id', '=', 'vehicles.vehicle_class_id')
            ->orderBy('vehicle_classes.sort')->orderBy('vehicle_classes.name')->orderByRaw('CAST(unit_number AS UNSIGNED), unit_number')
            ->select('vehicles.*')->get()->toBase();
    }

    /** @return Collection<int, Reservation> */
    public function bookings(): Collection
    {
        [$from, $to] = $this->range();

        return Reservation::query()->with(['customer', 'vehicleClass'])
            ->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed])
            ->where('pickup_at', '<', $to)->where('return_at', '>', $from)->orderBy('pickup_at')->get()->toBase();
    }

    /**
     * Where a booking sits in the row, as percentages of the range.
     *
     * @return array{left: float, width: float, cutStart: bool, cutEnd: bool}
     */
    public function place(Reservation $r): array
    {
        [$from, $to] = $this->range();
        $span = $to->getTimestamp() - $from->getTimestamp();
        $start = max($r->pickup_at->getTimestamp(), $from->getTimestamp());
        $end = min($r->return_at->getTimestamp(), $to->getTimestamp());

        return [
            'left' => round(($start - $from->getTimestamp()) / $span * 100, 3),
            'width' => max(round(($end - $start) / $span * 100, 3), 1.5),
            'cutStart' => $r->pickup_at->lessThan($from),
            'cutEnd' => $r->return_at->greaterThan($to),
        ];
    }

    /** Bar style key: booked, out, awaiting, license, done. */
    public function style(Reservation $r): string
    {
        return match (BookingStatus::for($r)->key) {
            'out', 'overdue' => 'out',
            'awaiting_payment' => 'awaiting',
            'license_review' => 'license',
            'returned', 'closed' => 'done',
            default => 'booked',
        };
    }

    public function move(int $reservationId, int $vehicleId, UnitAssignment $assign): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('reservations.edit'), 403);
        $r = Reservation::query()->findOrFail($reservationId);
        $v = Vehicle::query()->findOrFail($vehicleId);
        try {
            $assign->assign($r, $v, $user);
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('#'.$r->number.' is on Unit '.$v->unit_number)->send();
    }
}
