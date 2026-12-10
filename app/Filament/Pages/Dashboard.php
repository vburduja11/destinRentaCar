<?php

namespace App\Filament\Pages;

use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\TodayBoard;
use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Figma A01 "Dashboard" (378:1075), iPad 378:1465: the next handover, today's numbers, schedule and queues. */
class Dashboard extends BaseDashboard
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-dashboard';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.dashboard';

    public function getHeading(): string
    {
        return '';
    }

    public function board(): TodayBoard
    {
        return app(TodayBoard::class);
    }

    public function greeting(): string
    {
        $hour = (int) LocalTime::now()->format('G');
        $first = str((string) Auth::user()?->name)->before(' ')->toString();

        return ($hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening')).($first !== '' ? ', '.$first : '');
    }

    public function dateLine(): string
    {
        return LocalTime::now()->format('l, F j, Y').' · '.app(BusinessIdentity::class)->name().' office';
    }

    public function startPickup(int $reservationId): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('inspections.view'), 403);
        try {
            $inspection = app(Inspections::class)->start(Reservation::query()->findOrFail($reservationId), InspectionKind::Pickup, $user);
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->redirect(InspectionWizard::getUrl(['inspection' => $inspection->id]));
    }
}
