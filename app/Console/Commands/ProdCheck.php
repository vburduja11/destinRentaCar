<?php

namespace App\Console\Commands;

use App\Domain\Ops\ProductionCheck;
use Illuminate\Console\Command;

/** `make prod-check`: the docs/DEPLOY.md settings in this environment, pass or fail. */
class ProdCheck extends Command
{
    protected $signature = 'prod:check {--no-http : Skip the HTTPS, compression and cache header checks}';

    protected $description = 'Check this environment against docs/DEPLOY.md and print pass or fail';

    public function handle(ProductionCheck $check): int
    {
        $results = $check->run(http: ! $this->option('no-http'));

        foreach ($results as $r) {
            $this->line($r['pass']
                ? "<fg=green>PASS</>  {$r['name']}"
                : "<fg=red>FAIL</>  {$r['name']}".($r['detail'] ? " — {$r['detail']}" : ''));
        }

        $failed = count(array_filter($results, fn ($r) => ! $r['pass']));
        $this->newLine();
        $this->line($failed === 0 ? '<fg=green>Ready for production.</>' : "<fg=red>{$failed} of ".count($results).' checks failed.</> See docs/DEPLOY.md.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
