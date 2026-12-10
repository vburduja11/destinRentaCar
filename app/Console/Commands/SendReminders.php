<?php

namespace App\Console\Commands;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Support\LocalTime;
use Illuminate\Console\Command;

/** Hourly: "Agreement ready" within 3 days of pickup while unsigned (C06), and "Pickup reminder" the day before (C07). Each once. */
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
        $this->info($sent.' sent');

        return self::SUCCESS;
    }
}
