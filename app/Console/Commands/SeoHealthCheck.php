<?php

namespace App\Console\Commands;

use App\Domain\Site\Seo\SeoHealth;
use Illuminate\Console\Command;

/** Checks every public page for search problems and saves the result for Reports › SEO health. */
class SeoHealthCheck extends Command
{
    protected $signature = 'seo:health';

    protected $description = 'Check titles, descriptions, structured data, images and links on every public page';

    public function handle(SeoHealth $health): int
    {
        $report = $health->run();
        $issues = collect($report['pages'])->sum(fn ($p) => count($p['issues']));
        $this->info(count($report['pages']).' pages checked, '.$issues.' '.str('issue')->plural($issues).'.');

        return self::SUCCESS;
    }
}
