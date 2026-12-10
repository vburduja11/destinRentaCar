<?php

namespace App\Filament\Pages;

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\Reports as ReportData;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/** Money › Reports (Figma A13 396:4852). Owner and Manager only. */
class Reports extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-reports';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Reports';

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.reports.index';

    #[Url]
    public string $range = 'year';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reports.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Revenue and bookings. Owner and Manager only.';
    }

    public function period(): ReportPeriod
    {
        return ReportPeriod::make(array_key_exists($this->range, ReportPeriod::PRESETS) ? $this->range : 'year', $this->from, $this->to);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $reports = app(ReportData::class);
        $p = $this->period();

        return ['p' => $p, 'summary' => $reports->summary($p), 'months' => $reports->revenueByMonth($p)];
    }
}
