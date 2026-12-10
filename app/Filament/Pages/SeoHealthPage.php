<?php

namespace App\Filament\Pages;

use App\Domain\Site\Seo\SeoHealth;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;

/**
 * Money › SEO health (SEO part 6): titles, descriptions, structured data, images and links on every public
 * page. Owner and Manager. "Run check now" starts `php artisan seo:health` in its own process.
 */
class SeoHealthPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-reports';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'SEO health';

    protected static ?string $title = 'SEO health';

    protected static ?string $slug = 'seo-health';

    protected string $view = 'filament.reports.seo-health';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reports.view') ?? false;
    }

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

        return ['pages' => $pages, 'issues' => $pages->sum(fn ($p) => count($p['issues'])), 'checked' => $last !== null];
    }
}
