<?php

namespace App\Http\Controllers;

use App\Domain\Reservations\PhoneHandoff;
use App\Models\ReservationHold;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** GET /book/phone/{token} (signed, 15 minutes): the phone picks up the held car at the drivers step. */
class BookPhoneController
{
    public function __invoke(string $token, PhoneHandoff $handoff): RedirectResponse|Response
    {
        $hold = ReservationHold::query()->active()->where('token', $token)->first();
        if ($hold === null) {
            return response()->view('site.phone-expired', [], 410);
        }
        session()->put(PhoneHandoff::SESSION_KEY, $hold->token);

        return redirect()->route('book', $handoff->bookQuery($hold));
    }
}
