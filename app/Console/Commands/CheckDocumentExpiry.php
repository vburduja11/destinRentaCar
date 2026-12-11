<?php

namespace App\Console\Commands;

use App\Domain\Drivers\DocumentValidity;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Models\Driver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:check-expiry')]
#[Description('Nightly: approved licenses or insurance that end before an upcoming trip become "Expired"; the renter and staff are emailed.')]
class CheckDocumentExpiry extends Command
{
    public function handle(DocumentValidity $validity, Emails $emails): int
    {
        $marked = 0;
        Driver::query()->where('status', DriverStatus::Approved)->each(function (Driver $driver) use ($validity, $emails, &$marked) {
            foreach ($validity->upcoming($driver) as $r) {
                $ended = $validity->endsTooSoon($driver, $r);
                if ($ended === []) {
                    continue;
                }
                $flags = array_values(array_unique([...($driver->review_flags ?? []), ...array_map(fn ($d) => $d.'_expired', $ended)]));
                $driver->update(['status' => DriverStatus::Expired, 'review_flags' => $flags]);
                activity()->performedOn($r)->log('Nightly check: '.implode(' and ', $ended).' for '.$driver->name.' ends before the trip');
                $context = ['driver' => $driver, 'documents' => $ended];
                $once = 'expired:'.$driver->id.':'.implode(',', $ended);
                $emails->send(EmailKind::DocumentExpired, $r, $context, once: $once);
                $emails->send(EmailKind::StaffDocumentExpired, $r, $context, once: 'staff-'.$once);
                $marked++;
                break;
            }
        });
        $this->info("{$marked} drivers marked expired.");

        return self::SUCCESS;
    }
}
