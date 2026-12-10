<?php

namespace App\Console\Commands;

use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Driver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('licenses:remind')]
#[Description('Rule 23: remind staff once about each license waiting longer than the approval target.')]
class RemindLicenseReviews extends Command
{
    public function handle(DriverReview $review, Emails $emails): int
    {
        $hours = $review->targetHours();
        if ($hours === null) {
            $this->info('Rule 23 has no approval target: no reminders.');

            return self::SUCCESS;
        }
        $sent = 0;
        Driver::query()->where('status', DriverStatus::Pending)->where('submitted_at', '<=', now()->subHours($hours))
            ->each(function (Driver $driver) use ($emails, $hours, &$sent) {
                $r = $driver->reservations()->whereIn('reservations.status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])
                    ->where('pickup_at', '>', now()->subDay())->orderBy('pickup_at')->first();
                if ($r !== null) {
                    $sent += count($emails->send(EmailKind::StaffLicenseToReview, $r, ['driver' => $driver, 'overdue' => $hours],
                        once: 'overdue:'.$driver->id.':'.$driver->submitted_at?->getTimestamp()));
                }
            });
        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
