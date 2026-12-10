<?php

namespace App\Jobs;

use App\Domain\Ops\ProductionCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Queued every minute; when it runs, the queue worker is alive (`make prod-check`). */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put(ProductionCheck::QUEUE_HEARTBEAT, now()->timestamp, now()->addDay());
    }
}
