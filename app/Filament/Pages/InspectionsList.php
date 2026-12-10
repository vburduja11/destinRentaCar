<?php

namespace App\Filament\Pages;

use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Inspections: what to inspect today first, then the ones in progress and the latest done (spec Admin §7). */
class InspectionsList extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-inspections';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Inspections';

    protected static ?string $slug = 'inspections';

    protected string $view = 'filament.inspections.index';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('inspections.view') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = (new self)->todo()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function getSubheading(): string
    {
        return 'Five steps on the iPad. Each step saves, so you can stop and resume.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * Pickups today without a finished pickup inspection, and cars due back today (or late) without a return one.
     *
     * @return Collection<int, array{reservation: Reservation, kind: InspectionKind, at: Carbon, open: Inspection|null}>
     */
    public function todo(): Collection
    {
        $end = LocalTime::now()->endOfDay()->utc();
        $start = LocalTime::now()->startOfDay()->utc();

        $pickups = Reservation::query()->with(['customer', 'vehicleClass', 'vehicle', 'inspections'])
            ->where('status', ReservationStatus::Confirmed)->whereBetween('pickup_at', [$start, $end])->get()
            ->map(fn (Reservation $r) => ['reservation' => $r, 'kind' => InspectionKind::Pickup, 'at' => $r->pickup_at]);
        $returns = Reservation::query()->with(['customer', 'vehicleClass', 'vehicle', 'inspections'])
            ->where('status', ReservationStatus::CheckedOut)->where('return_at', '<=', $end)->get()
            ->map(fn (Reservation $r) => ['reservation' => $r, 'kind' => InspectionKind::Return, 'at' => $r->return_at]);

        return $pickups->concat($returns)
            ->map(fn (array $row) => $row + ['open' => $row['reservation']->inspections->first(fn (Inspection $i) => $i->kind === $row['kind'] && $i->status === InspectionStatus::InProgress)])
            ->reject(fn (array $row) => $row['reservation']->inspections->contains(fn (Inspection $i) => $i->kind === $row['kind'] && $i->status === InspectionStatus::Completed))
            ->sortBy(fn (array $row) => $row['at']->getTimestamp())->values();
    }

    /** @return Collection<int, Inspection> */
    public function recent(): Collection
    {
        return Inspection::query()->with(['reservation.customer', 'vehicle', 'staff'])->where('status', InspectionStatus::Completed)
            ->latest('completed_at')->limit(20)->get();
    }

    public function start(int $reservationId, string $kind): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('inspections.view'), 403);
        $reservation = Reservation::query()->findOrFail($reservationId);

        try {
            $inspection = app(Inspections::class)->start($reservation, InspectionKind::from($kind), $user);
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }

        $this->redirect(InspectionWizard::getUrl(['inspection' => $inspection->id]));
    }
}
