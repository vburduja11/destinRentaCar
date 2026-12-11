<?php

namespace App\Console\Commands;

use App\Domain\Agency\WeeklyReport;
use Illuminate\Console\Command;

/** Monday morning: the agency's SEO report, to Agency accounts only (never the owner). */
class AgencyWeeklyReport extends Command
{
    protected $signature = 'agency:weekly-report';

    protected $description = 'Email the weekly SEO report to the agency';

    public function handle(WeeklyReport $report): int
    {
        $sent = $report->send();
        $this->info($sent === 0 ? 'No agency account: nothing sent.' : "Weekly SEO report sent to {$sent} agency ".str('account')->plural($sent).'.');

        return self::SUCCESS;
    }
}
