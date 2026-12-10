<?php

namespace App\Filament\Pages;

use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\TodayBoard;
use App\Models\Reservation;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Figma A02 "iPad · Counter — today" (379:1495): today's customers, one tap to the next step. */
class Counter extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-counter';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Counter';

    protected static ?string $slug = 'counter';

    protected string $view = 'filament.counter';

    #[Url]
    public string $tab = 'pickups';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Today, '.LocalTime::now()->format('D M j').' · tap a customer to start';
    }

    /** @return Collection<int, array{kind: string, reservation: Reservation}> */
    public function cards(): Collection
    {
        $board = app(TodayBoard::class);
        $pickups = $board->pickups()->map(fn (Reservation $r) => ['kind' => 'pickup', 'reservation' => $r]);
        $returns = $board->returns()->map(fn (Reservation $r) => ['kind' => 'return', 'reservation' => $r]);

        return match ($this->tab) {
            'returns' => $returns->values()->toBase(),
            'all' => $pickups->toBase()->merge($returns->toBase())->sortBy(fn (array $c) => $c['kind'] === 'pickup' ? $c['reservation']->pickup_at : $c['reservation']->return_at)->values(),
            default => $pickups->values()->toBase(),
        };
    }

    /** @return array{pickups: int, returns: int} */
    public function counts(): array
    {
        $board = app(TodayBoard::class);

        return ['pickups' => $board->pickups()->count(), 'returns' => $board->returns()->count()];
    }

    public function start(int $reservationId, string $kind): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('inspections.view'), 403);
        try {
            $inspection = app(Inspections::class)->start(Reservation::query()->findOrFail($reservationId), InspectionKind::from($kind), $user);
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->redirect(InspectionWizard::getUrl(['inspection' => $inspection->id]));
    }
}
