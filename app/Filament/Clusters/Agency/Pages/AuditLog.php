<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Filament\Clusters\Agency\AgencyPage;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

/** Agency › Audit log: who changed what (settings, SEO, staff, bookings), newest first, filterable by area. */
class AuditLog extends AgencyPage
{
    use WithPagination;

    protected string $view = 'filament.agency.audit-log';

    protected static ?string $title = 'Audit log';

    protected static ?string $slug = 'audit-log';

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    #[Url(as: 'log')]
    public string $log = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return list<string> */
    public function logs(): array
    {
        return Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values()->all();
    }

    /** @return LengthAwarePaginator<int, Activity> */
    public function entries(): LengthAwarePaginator
    {
        return Activity::query()->with('causer')
            ->when($this->log !== '', fn ($q) => $q->where('log_name', $this->log))
            ->when(trim($this->search) !== '', fn ($q) => $q->where('description', 'like', '%'.trim($this->search).'%'))
            ->latest('id')->paginate(50);
    }
}
