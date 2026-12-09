<?php

namespace App\Console\Commands;

use App\Domain\Reservations\HoldManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('holds:release-expired')]
#[Description('Release checkout holds that have run out of time')]
class ReleaseExpiredHolds extends Command
{
    public function handle(HoldManager $holds): int
    {
        $count = $holds->releaseExpired();
        $this->info($count.' checkout '.str('hold')->plural($count).' released.');

        return self::SUCCESS;
    }
}
