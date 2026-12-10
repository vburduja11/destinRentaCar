<?php

namespace App\Console\Commands;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\AirportHandoffs;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Support\LocalTime;
use Illuminate\Console\Command;

/** Hourly, each once: "Agreement ready" within 3 days of pickup while unsigned (C06), "Pickup reminder" the day before (C07), airport drop-off instructions the day before return (C14). */
class SendReminders extends Command
{
    protected $signature = 'emails:reminders';

    protected $description = 'Send agreement-ready and pickup reminder emails that are due';

    public function handle(Emails $emails): int
    {
        $tomorrow = LocalTime::format(now()->addDay(), 'Y-m-d');
        $sent = 0;
        Reservation::query()->where('status', ReservationStatus::Confirmed)
            ->whereBetween('pickup_at', [now(), now()->addDays(3)])
            ->each(function (Reservation $r) use ($emails, $tomorrow, &$sent) {
                if ($r->agreements()->whereNotIn('status', [AgreementStatus::Signed, AgreementStatus::Voided])->exists()) {
                    $sent += count($emails->send(EmailKind::AgreementReady, $r, once: 'agreement'));
                }
                if (LocalTime::format($r->pickup_at, 'Y-m-d') === $tomorrow) {
                    $sent += count($emails->send(EmailKind::PickupReminder, $r, once: 'tomorrow'));
                }
            });
        // C14: airport returns tomorrow, car still out.
        $airports = app(AirportHandoffs::class);
        Reservation::query()->where('status', ReservationStatus::CheckedOut)
            ->whereBetween('return_at', [now(), now()->addDays(2)])
            ->each(function (Reservation $r) use ($emails, $airports, $tomorrow, &$sent) {
                if ($airports->isAirportReturn($r) && LocalTime::format($r->return_at, 'Y-m-d') === $tomorrow) {
                    $sent += count($emails->send(EmailKind::AirportDropOff, $r, once: 'dropoff'));
                }
            });
        $this->info($sent.' sent');

        return self::SUCCESS;
    }
}
