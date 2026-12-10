<?php

namespace App\Http\Controllers\Manage;

use App\Domain\Manage\ManageAccess;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The emailed link (signed, 30 minutes): this browser may manage the booking for a few hours. */
class OpenBookingController
{
    private const PAGES = ['dashboard' => 'manage.dashboard', 'dates' => 'manage.dates', 'add' => 'manage.add', 'cancel' => 'manage.cancel', 'pay' => 'manage.pay', 'deposit-card' => 'manage.deposit-card'];

    public function __invoke(Request $request, string $number, ManageAccess $access): RedirectResponse
    {
        $reservation = Reservation::query()->where('number', $number)->firstOrFail();
        $request->session()->regenerate();
        $access->grant($reservation);

        return redirect()->route(self::PAGES[(string) $request->query('to')] ?? 'manage.dashboard', $reservation->number);
    }
}
