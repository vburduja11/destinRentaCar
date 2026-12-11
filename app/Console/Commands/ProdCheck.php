<?php

namespace App\Console\Commands;

use App\Domain\Ops\ProductionCheck;
use Illuminate\Console\Command;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** `make prod-check` (over SSH): the docs/DEPLOY-CHEMICLOUD.md settings on this server, pass or fail. */
class ProdCheck extends Command
{
    protected $signature = 'prod:check
        {--no-http : Skip the HTTPS, redirect, compression, cache header, sitemap and robots checks}
        {--mail= : Also send a test email to this address through the SMTP settings}';

    protected $description = 'Check this environment against docs/DEPLOY-CHEMICLOUD.md and print pass or fail';

    public function handle(): int
    {
        $results = ProductionCheck::forThisServer()->run(http: ! $this->option('no-http'));

        if (filled($to = $this->option('mail'))) {
            $results[] = $this->testEmail((string) $to);
        }

        foreach ($results as $r) {
            $this->line($r['pass']
                ? "<fg=green>PASS</>  {$r['name']}"
                : "<fg=red>FAIL</>  {$r['name']}".($r['detail'] ? " — {$r['detail']}" : ''));
        }

        $failed = count(array_filter($results, fn ($r) => ! $r['pass']));
        $this->newLine();
        $this->line($failed === 0 ? '<fg=green>Ready for production.</>' : "<fg=red>{$failed} of ".count($results).' checks failed.</> See docs/DEPLOY-CHEMICLOUD.md.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{name: string, pass: bool, detail: string} */
    private function testEmail(string $to): array
    {
        $name = "Test email sent to {$to}";
        try {
            Mail::to($to)->send((new Mailable)
                ->subject('Destin Rent A Car: test email from prod:check')
                ->html('<p>This test email was sent by <code>php artisan prod:check</code> on '.e((string) config('app.url')).'. SMTP works.</p>'));
        } catch (Throwable $e) {
            return ['name' => $name, 'pass' => false, 'detail' => class_basename($e).': '.str($e->getMessage())->limit(160)];
        }

        return ['name' => $name, 'pass' => true, 'detail' => ''];
    }
}
