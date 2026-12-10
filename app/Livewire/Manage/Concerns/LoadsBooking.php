<?php

namespace App\Livewire\Manage\Concerns;

use App\Domain\Manage\ManageAccess;
use App\Models\Reservation;
use Livewire\Attributes\Locked;

/** Every Manage My Booking page: the booking from the URL, re-checked against this browser's grant on each request. */
trait LoadsBooking
{
    #[Locked]
    public string $number = '';

    public function bootLoadsBooking(): void
    {
        if ($this->number !== '' && ! app(ManageAccess::class)->granted($this->number)) {
            $this->redirectRoute('booking.manage', ['number' => $this->number]);
        }
    }

    public function booking(): Reservation
    {
        return Reservation::query()->with(['vehicleClass', 'customer', 'pickupLocation', 'returnLocation', 'hold'])->where('number', $this->number)->firstOrFail();
    }
}
