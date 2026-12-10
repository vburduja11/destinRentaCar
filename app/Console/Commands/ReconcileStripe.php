<?php

namespace App\Console\Commands;

use App\Domain\Payments\StripeReconcile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stripe:reconcile')]
#[Description('Compare the last 36 hours of Stripe payments, holds and refunds with the admin; log and email differences.')]
class ReconcileStripe extends Command
{
    public function handle(StripeReconcile $reconcile): int
    {
        $differences = $reconcile->run();
        $this->info($differences === [] ? 'Stripe and the admin match.' : count($differences).' difference(s) logged and emailed to staff.');
        foreach ($differences as $line) {
            $this->line('  · '.$line);
        }

        return self::SUCCESS;
    }
}
