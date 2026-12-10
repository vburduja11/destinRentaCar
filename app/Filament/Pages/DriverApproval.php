<?php

namespace App\Filament\Pages;

use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Settings\Policy;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Url as QueryString;

/** Figma A10 "Driver approval — one at a time" (395:3759). Staff check each license by hand (rules 22–24). */
class DriverApproval extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-driver-approval';

    protected static string|\UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Driver approval';

    protected static ?string $slug = 'driver-approval';

    protected string $view = 'filament.drivers.driver-approval';

    /** @var array<string, bool> check key => ticked */
    public array $checks = [];

    public string $reason = '';

    /** Insurance card end date, read off the card by staff (Y-m-d). */
    public string $insuranceExpires = '';

    /** Which button opened the reason dialog: photo | reject. */
    public string $reasonFor = 'photo';

    /** @var list<int> drivers skipped for now in this visit */
    public array $skipped = [];

    #[QueryString]
    public ?int $driver = null;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('drivers.view') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Driver::query()->where('status', DriverStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /** Figma has no breadcrumb here. */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string
    {
        $waiting = $this->waiting();
        $how = 'How IDs are checked: by our staff, by hand';

        return $waiting === 0 ? $how : $this->position($this->current()).' of '.$waiting.' waiting · '.$how;
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('skipForNow')->label('Skip for now')->link()->size(Size::Large)
                ->visible(fn () => $this->waiting() > 1)
                ->action(fn () => $this->skip()),
        ];
    }

    public function current(): ?Driver
    {
        $queue = app(DriverReview::class)->queue();
        // Opened from a booking (?driver=…): that driver first, whatever their place in the queue.
        $driver = $this->driver !== null ? (clone $queue)->whereKey($this->driver)->with(['images.views', 'reservations'])->first() : null;
        $driver ??= (clone $queue)->whereNotIn('id', $this->skipped)->with(['images.views', 'reservations'])->first();
        if ($driver === null && $this->skipped !== []) {
            // Everyone left was skipped: start again from the top.
            $this->skipped = [];
            $driver = $queue->with(['images.views', 'reservations'])->first();
        }

        return $driver;
    }

    public function waiting(): int
    {
        return Driver::query()->where('status', DriverStatus::Pending)->count();
    }

    public function position(?Driver $driver): int
    {
        if ($driver === null) {
            return 0;
        }
        $ids = app(DriverReview::class)->queue()->pluck('id')->all();

        return (int) array_search($driver->id, $ids, true) + 1;
    }

    public function nextTrip(Driver $driver): ?Reservation
    {
        return $driver->reservations->sortBy('pickup_at')->first();
    }

    /** @return array<string, string> */
    public function checklist(): array
    {
        return app(DriverReview::class)->checklist();
    }

    public function canDecide(): bool
    {
        $user = Auth::user();

        return $user instanceof User && app(DriverReview::class)->canDecide($user);
    }

    public function approverLine(): string
    {
        return 'Only '.implode(' and ', app(DriverReview::class)->approverRoles()).' can approve drivers.';
    }

    public function imageUrl(int $imageId, string $publicId): string
    {
        return URL::temporarySignedRoute('admin.license-image', now()->addMinutes(5), ['image' => $publicId]);
    }

    public function minimumAge(): mixed
    {
        return app(Policy::class)->get('drivers.min_age');
    }

    public function when(\DateTimeInterface $at): string
    {
        $local = LocalTime::fromUtc($at);
        $today = LocalTime::fromUtc(now())->startOfDay();
        $day = match (true) {
            $local->isSameDay($today) => 'today',
            $local->isSameDay($today->addDay()) => 'tomorrow',
            default => $local->format('D, M j'),
        };

        return $day.' '.$local->format('g:i A');
    }

    public function approve(): void
    {
        $this->decide(fn (DriverReview $review, Driver $driver, User $user) => $review->approve($driver, $user, array_keys(array_filter($this->checks))), 'Driver approved', 'The booking now shows License OK.');
    }

    public function askForNewPhoto(): void
    {
        $this->decide(fn (DriverReview $review, Driver $driver, User $user) => $review->askForNewPhoto($driver, $user, $this->reason), 'New photo requested', 'The booking shows Needs a new photo with your reason.');
    }

    public function reject(): void
    {
        $this->decide(fn (DriverReview $review, Driver $driver, User $user) => $review->reject($driver, $user, $this->reason), 'Driver not approved', 'Open the booking to settle the refund (rule 24).');
    }

    /** Staff read the end date off the insurance card; flagged on screen if it ends before the return. */
    public function saveInsuranceExpiry(): void
    {
        $driver = $this->current();
        abort_if($driver === null, 404);
        $this->validate(['insuranceExpires' => ['required', 'date_format:Y-m-d']], [], ['insuranceExpires' => 'insurance end date']);
        $driver->update(['insurance_expires' => $this->insuranceExpires]);
        $this->driver = $driver->id;   // stay on this driver
        activity()->performedOn($driver)->causedBy(Auth::user())->log('Insurance end date recorded');
        Notification::make()->success()->title('Insurance end date saved')->send();
    }

    public function skip(): void
    {
        $driver = $this->current();
        if ($driver !== null) {
            $this->skipped[] = $driver->id;
        }
        $this->resetForm();
    }

    /** @param \Closure(DriverReview, Driver, User): void $action */
    private function decide(\Closure $action, string $title, string $body): void
    {
        $driver = $this->current();
        $user = Auth::user();
        if ($driver === null || ! $user instanceof User) {
            return;
        }
        try {
            $action(app(DriverReview::class), $driver, $user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }
        $this->resetForm();
        $this->dispatch('close-modal', id: 'driver-reason');
        Notification::make()->success()->title($title)->body($body)->send();
    }

    private function resetForm(): void
    {
        $this->driver = null;
        $this->checks = [];
        $this->reason = '';
        $this->insuranceExpires = '';
        $this->resetErrorBag();
    }
}
