<?php

namespace App\Filament\Pages;

use App\Domain\Delivery\LocationType;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Reservations\BookingStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use App\Support\Money;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Figma A03 "Reservations" (380:1801): every booking, online, phone and walk-in. A row opens the booking (A05). */
class Reservations extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-reservations';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Reservations';

    protected static ?string $slug = 'reservations';

    protected string $view = 'filament.reservations.index';

    public const TABS = ['today' => 'Today', 'upcoming' => 'Upcoming', 'out' => 'Out now', 'returns' => 'Returns due', 'attention' => 'Needs attention', 'cancelled' => 'Cancelled', 'all' => 'All'];

    public const SOURCES = ['web' => 'Online', 'phone' => 'Phone', 'walk_in' => 'Walk-in'];

    /** Counted tabs; Cancelled and All show no count (Figma A03). */
    private const COUNTED = ['today', 'upcoming', 'out', 'returns', 'attention'];

    #[Url]
    public string $tab = 'today';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $place = '';

    #[Url(as: 'class')]
    public string $vehicleClass = '';

    #[Url]
    public string $source = '';

    #[Url(as: 'unpaid')]
    public bool $awaitingPayment = false;

    #[Url(as: 'license')]
    public bool $licenseReview = false;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Every booking, online, phone and walk-in. Click a row to open the booking.';
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return collect(self::COUNTED)->mapWithKeys(fn (string $t) => [$t => self::tabQuery($t)->count()])->all();
    }

    /** @return Builder<Reservation> */
    public static function tabQuery(string $tab): Builder
    {
        $day = LocalTime::now()->startOfDay();
        [$start, $end] = [LocalTime::toUtc($day->toDateTimeString()), LocalTime::toUtc($day->addDay()->toDateTimeString())];
        $q = Reservation::query();
        $live = [ReservationStatus::PendingPayment, ReservationStatus::Confirmed];

        return match ($tab) {
            'today' => $q->where('status', '!=', ReservationStatus::Cancelled)->where(fn (Builder $w) => $w
                ->where(fn (Builder $p) => $p->whereIn('status', $live)->whereBetween('pickup_at', [$start, $end]))
                ->orWhere(fn (Builder $r) => $r->where('status', ReservationStatus::CheckedOut)->where('return_at', '<', $end))),
            'upcoming' => $q->whereIn('status', $live)->where('pickup_at', '>=', $end),
            'out' => $q->where('status', ReservationStatus::CheckedOut),
            'returns' => $q->where('status', ReservationStatus::CheckedOut)->where('return_at', '<', $end),
            'attention' => $q->where(fn (Builder $w) => $w
                ->where('status', ReservationStatus::PendingPayment)
                ->orWhere(fn (Builder $o) => $o->where('status', ReservationStatus::CheckedOut)->where('return_at', '<', now()))
                ->orWhere(fn (Builder $c) => $c->where('status', ReservationStatus::Confirmed)->where(fn (Builder $x) => $x
                    ->whereHas('changes', fn (Builder $ch) => $ch->where('status', ChangeStatus::Requested))
                    ->orWhereHas('drivers', fn (Builder $d) => $d->whereIn('status', self::reviewStatuses()))))),
            'cancelled' => $q->where('status', ReservationStatus::Cancelled),
            default => $q,
        };
    }

    /** @return list<DriverStatus> */
    private static function reviewStatuses(): array
    {
        return [DriverStatus::Pending, DriverStatus::NeedsPhoto, DriverStatus::Rejected, DriverStatus::Expired];
    }

    /** @return Builder<Reservation> */
    private function query(): Builder
    {
        $q = self::tabQuery($this->tab)->with(['customer', 'vehicleClass', 'vehicle', 'pickupLocation']);
        $term = trim($this->search);
        if ($term !== '') {
            $digits = preg_replace('/\D/', '', $term);
            $q->where(fn (Builder $w) => $w
                ->where('number', 'like', '%'.ltrim(strtoupper($term), '#').'%')
                ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")
                    ->when(strlen((string) $digits) >= 4, fn (Builder $p) => $p->orWhereRaw("REGEXP_REPLACE(phone, '[^0-9]', '') like ?", ["%{$digits}%"])))
                ->orWhereHas('vehicle', fn (Builder $v) => $v->where('plate', 'like', "%{$term}%"))
                ->orWhereHas('payments', fn (Builder $p) => $p->where('stripe_payment_intent_id', $term)));
        }
        if ($this->place === 'custom') {
            $q->whereNotNull('pickup_address');
        } elseif ($this->place !== '') {
            $q->where('pickup_location_id', (int) $this->place)->whereNull('pickup_address');
        }
        $q->when($this->vehicleClass !== '', fn (Builder $c) => $c->where('vehicle_class_id', (int) $this->vehicleClass))
            ->when($this->source !== '', fn (Builder $s) => $s->where('source', $this->source))
            ->when($this->awaitingPayment, fn (Builder $p) => $p->where('status', ReservationStatus::PendingPayment))
            ->when($this->licenseReview, fn (Builder $l) => $l->whereHas('drivers', fn (Builder $d) => $d->whereIn('status', self::reviewStatuses())));

        return match ($this->tab) {
            'upcoming' => $q->orderBy('pickup_at'),
            'out', 'returns' => $q->orderBy('return_at'),
            'cancelled', 'all' => $q->orderByDesc('pickup_at'),
            default => $q->orderBy('pickup_at'),
        };
    }

    /** @return Collection<int, Reservation> */
    public function rows(): Collection
    {
        return $this->query()->limit(200)->get();
    }

    public function total(): int
    {
        return self::tabQuery($this->tab)->count();
    }

    /** @return array<string, string> */
    public function places(): array
    {
        $places = [];
        foreach (Location::query()->orderBy('id')->get() as $l) {
            $places[(string) $l->id] = $l->type === LocationType::Office ? 'Our office' : $l->siteTitle();
        }

        return $places + ['custom' => 'Custom location'];
    }

    /** @return array<string, string> */
    public function classes(): array
    {
        return VehicleClass::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    public static function placeLabel(Reservation $r): string
    {
        return $r->pickup_address !== null ? 'Custom location' : ($r->pickupLocation?->type === LocationType::Office ? 'Our office' : ($r->pickupLocation?->siteTitle() ?? '—'));
    }

    public static function dates(Reservation $r): string
    {
        return LocalTime::format($r->pickup_at, 'M j').' – '.LocalTime::format($r->return_at, 'M j');
    }

    public static function carLabel(Reservation $r): string
    {
        return $r->vehicleClass->displayName();
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->query()->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Booking', 'Source', 'Customer', 'Email', 'Car', 'Pickup (Central)', 'Return (Central)', 'Place', 'Status', 'Total', 'To pay']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->number, self::SOURCES[$r->source] ?? $r->source, $r->customer?->name, $r->customer?->email, self::carLabel($r),
                    LocalTime::format($r->pickup_at, 'Y-m-d g:i A'), LocalTime::format($r->return_at, 'Y-m-d g:i A'), self::placeLabel($r),
                    BookingStatus::for($r)->label, Money::format($r->total_cents), Money::format(max(0, $r->balanceCents())),
                ]);
            }
            fclose($out);
        }, 'reservations.csv', ['Content-Type' => 'text/csv']);
    }
}
