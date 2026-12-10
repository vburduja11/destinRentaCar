<?php

namespace App\Console\Commands;

use App\Domain\Deposits\Deposits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('deposits:run')]
#[Description('Place due deposit holds, settle released ones and renew or flag holds that expire soon.')]
class RunDeposits extends Command
{
    public function handle(Deposits $deposits): int
    {
        $done = $deposits->runDue();
        $this->info(sprintf('Placed %d, settled %d, renewed %d, flagged %d.', $done['placed'], $done['settled'], $done['renewed'], $done['alerted']));

        return self::SUCCESS;
    }
}
