<?php

namespace App\Filament\Pages;

use App\Domain\Customers\CustomerBlocks;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Privacy\CustomerPrivacy;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Figma A10b "Customer profile" (395:4044): trips, money, and ID details masked to the last 4.
 * "Show (logged)" reveals them for this page view, and the view is written to the activity log.
 */
class CustomerProfile extends Page
{
    protected static ?string $slug = 'customers/{customer}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.customers.profile';

    #[Locked]
    public int $customerId = 0;

    public bool $revealed = false;

    public string $blockReason = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function mount(int|string $customer): void
    {
        $this->customerId = Customer::query()->findOrFail((int) $customer)->id;
    }

    public function customer(): Customer
    {
        return Customer::query()->findOrFail($this->customerId);
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getTitle(): string
    {
        return $this->customer()->name;
    }

    /** @return Collection<int, Reservation> */
    public function trips(): Collection
    {
        return $this->customer()->reservations()->with('vehicleClass')->orderByDesc('pickup_at')->get();
    }

    public function paidCents(): int
    {
        $ids = $this->customer()->reservations()->pluck('id');
        $in = (int) Payment::query()->whereIn('reservation_id', $ids)->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')->sum('amount_cents');
        $out = (int) Refund::query()->whereIn('reservation_id', $ids)->whereIn('status', ['pending', 'succeeded'])->sum('amount_cents');

        return $in - $out;
    }

    public function awaitingCents(): int
    {
        return (int) $this->trips()->where('status', ReservationStatus::PendingPayment)->sum(fn (Reservation $r) => max(0, $r->balanceCents()));
    }

    /** The renter's own driver record (the newest), for ID details. */
    public function driver(): ?Driver
    {
        $c = $this->customer();

        return Driver::query()->where('customer_id', $c->id)->where('name', $c->name)->latest('id')->first()
            ?? Driver::query()->where('customer_id', $c->id)->latest('id')->first();
    }

    /** Notion I8 customer data request (Owner only): a copy, or anonymise keeping the financial records. */
    protected function getHeaderActions(): array
    {
        $owner = fn (): bool => Auth::user()?->can('customers.privacy') ?? false;

        return [
            Action::make('exportData')->label('Export data')->color('gray')->visible($owner)
                ->url(fn () => route('admin.customers.export', $this->customer())),
            Action::make('anonymise')->label('Anonymise')->color('danger')->visible($owner)
                ->requiresConfirmation()->modalHeading('Anonymise this customer?')
                ->modalDescription('Removes their name, contact details, ID numbers, license photos, saved card and the stored copies of their emails. Bookings, payments and agreements stay for the records the law requires. This cannot be undone.')
                ->action(function () {
                    $user = Auth::user();
                    abort_unless($user instanceof User && $user->can('customers.privacy'), 403);
                    try {
                        app(CustomerPrivacy::class)->anonymise($this->customer(), $user);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

                        return;
                    }
                    Notification::make()->success()->title('Customer anonymised')->send();
                }),
        ];
    }

    public function block(CustomerBlocks $blocks): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('customers.block'), 403);
        $blocks->block($this->customer(), $user, $this->blockReason);
        $this->blockReason = '';
        Notification::make()->success()->title($this->customer()->name.' is blocked')->body('They cannot book online or by phone until unblocked.')->send();
    }

    public function unblock(CustomerBlocks $blocks): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('customers.block'), 403);
        $blocks->unblock($this->customer(), $user);
        Notification::make()->success()->title($this->customer()->name.' is unblocked')->send();
    }

    public function reveal(): void
    {
        abort_unless(Auth::user()?->can('drivers.view'), 403);
        $driver = $this->driver();
        if ($driver === null) {
            return;
        }
        $this->revealed = true;
        activity()->performedOn($driver)->causedBy(Auth::user())->log('ID details shown on the customer profile');
    }
}
