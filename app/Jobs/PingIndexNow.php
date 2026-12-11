<?php

namespace App\Jobs;

use App\Domain\Agency\IndexNow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends new or changed public URLs to IndexNow, off the request. */
class PingIndexNow implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  list<string>  $urls */
    public function __construct(public array $urls) {}

    public function handle(IndexNow $indexNow): void
    {
        $indexNow->ping($this->urls);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600];
    }
}
