<?php

namespace App\Filament\Pages;

use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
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
