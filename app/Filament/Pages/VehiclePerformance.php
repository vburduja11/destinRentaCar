<?php

namespace App\Filament\Pages;

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\Reports as ReportData;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/** Money › Vehicle performance: revenue, days rented, costs and net per car. Owner and Manager only. */
class VehiclePerformance extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-vehicle-performance';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Vehicle performance';

    protected static ?string $title = 'Vehicle performance';

    protected static ?string $slug = 'vehicle-performance';

    protected string $view = 'filament.reports.vehicles';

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
        return 'Revenue, days rented and net per car, after the costs logged in Fleet.';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $p = ReportPeriod::make(array_key_exists($this->range, ReportPeriod::PRESETS) ? $this->range : 'year', $this->from, $this->to);

        return ['p' => $p, 'rows' => app(ReportData::class)->vehicles($p)];
    }
}
