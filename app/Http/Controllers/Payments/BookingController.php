<?php

namespace App\Http\Controllers\Payments;

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Agreements\AgreementSigning;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Settings\BusinessIdentity;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Throwable;

/** After payment: the bank-check return page, the confirmation (step 8) and its calendar file. */
class BookingController
{
    /** Where Stripe sends the renter back after a redirect (3-D Secure, wallets). */
    public function return(Request $request, PaymentGateway $gateway, PaymentRecorder $recorder): RedirectResponse
    {
        $payment = Payment::firstWhere('stripe_payment_intent_id', (string) $request->query('payment_intent'));
        if ($payment === null) {
            return redirect()->route('book');
        }

        try {
            $reservation = $recorder->succeeded($gateway->retrievePaymentIntent((string) $payment->stripe_payment_intent_id));
        } catch (Throwable $e) {
            report($e);
            $reservation = null;
        }

        return $reservation !== null
            ? redirect()->to(self::afterPaymentUrl($reservation))
            : redirect()->route('book')->with('payment', $payment->needs_refund
                ? 'Your payment went through, but the car was taken after your hold ended. We will refund you in full and call you.'
                : 'We could not confirm your payment. Your card has not been charged twice. Try again or call us.');
    }

    public static function confirmationUrl(Reservation $reservation): string
    {
        return URL::signedRoute('booking.confirmed', $reservation->number);
    }

    public static function agreementUrl(Reservation $reservation): string
    {
        return URL::signedRoute('booking.agreement', $reservation->number);
    }

    /** Step 7 (sign online) when rule 25 or an airport pickup asks for it and it is not signed yet; otherwise step 8. */
    public static function afterPaymentUrl(Reservation $reservation): string
    {
        $agreement = AgreementIssuer::current($reservation);

        return $agreement !== null && ! $agreement->isSigned() && app(AgreementSigning::class)->signsOnline($reservation)
            ? self::agreementUrl($reservation)
            : self::confirmationUrl($reservation);
    }

    public function confirmed(string $number, BusinessIdentity $business): View
    {
        $reservation = Reservation::query()->with(['vehicleClass', 'customer', 'pickupLocation', 'returnLocation', 'payments'])->where('number', $number)->firstOrFail();

        return view('site.booking.confirmed', [
            'reservation' => $reservation,
            'payment' => $reservation->payments->firstWhere('purpose', 'booking'),
            'business' => $business,
            'calendarUrl' => URL::signedRoute('booking.calendar', $number),
            'agreement' => AgreementIssuer::current($reservation),
            'signsOnline' => app(AgreementSigning::class)->signsOnline($reservation),
            'agreementUrl' => self::agreementUrl($reservation),
        ]);
    }

    /** An .ics file with the pickup, in UTC. */
    public function calendar(string $number, BusinessIdentity $business): Response
    {
        $reservation = Reservation::query()->with(['vehicleClass', 'pickupLocation'])->where('number', $number)->firstOrFail();
        $where = $reservation->pickupLocation->name ?? trim(($reservation->pickup_address ?? '').' '.($reservation->pickup_zip ?? ''));
        $esc = fn (string $v) => addcslashes($v, ",;\\\n");

        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.$esc($business->name()).'//Booking//EN',
            'BEGIN:VEVENT',
            'UID:'.$reservation->number.'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$reservation->pickup_at->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$reservation->pickup_at->utc()->addMinutes(30)->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc('Pickup: '.$reservation->number.' · '.$reservation->vehicleClass->displayName()),
            'LOCATION:'.$esc($where),
            'DESCRIPTION:'.$esc('Return '.LocalTime::format($reservation->return_at, 'D, M j · g:i A').'. Manage your booking at '.route('booking.manage').'.'),
            'END:VEVENT',
            'END:VCALENDAR',
        ])."\r\n";

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$reservation->number.'.ics"',
        ]);
    }
}
