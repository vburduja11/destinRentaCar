<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Site\Seo\SeoHealth;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Process;

/**
 * Agency › SEO health (SEO part 6, moved in phase 2): titles, descriptions, structured data, images, links and
 * the name/address/phone check on every public page. Agency only. "Run check now" runs `php artisan seo:health`.
 */
class SeoHealthPage extends AgencyPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-reports';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'SEO health';

    protected static ?string $title = 'SEO health';

    protected static ?string $slug = 'seo-health';

    protected string $view = 'filament.reports.seo-health';

    public function getSubheading(): string
    {
        $last = app(SeoHealth::class)->last();

        return $last
            ? 'Last checked '.LocalTime::format(CarbonImmutable::parse($last['checked_at']), 'M j, Y · g:i A').'. Checked again every morning.'
            : 'Not checked yet. Checks run every morning, or now with the button.';
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('Run check now')->action(function () {
                $result = Process::path(base_path())->timeout(180)->run([PHP_BINARY, 'artisan', 'seo:health']);
                $result->successful()
                    ? Notification::make()->success()->title('SEO check done')->body(trim($result->output()))->send()
                    : Notification::make()->danger()->title('The SEO check did not finish')->body('Try again in a minute.')->send();
            }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $last = app(SeoHealth::class)->last();
        $pages = collect($last['pages'] ?? []);

        return ['pages' => $pages, 'issues' => $pages->sum(fn ($p) => count($p['issues'])), 'checked' => $last !== null, 'nap' => $last['nap'] ?? []];
    }
}
