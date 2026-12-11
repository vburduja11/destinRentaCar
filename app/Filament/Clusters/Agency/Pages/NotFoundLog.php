<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Agency\NotFoundLog as Log404;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Models\NotFoundHit;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/** Agency › 404 log: public paths that answered "not found", most hits first, each with "Create redirect". */
class NotFoundLog extends AgencyPage
{
    protected string $view = 'filament.agency.not-found';

    protected static ?string $title = '404 log';

    protected static ?string $slug = 'not-found';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationCircle;

    /** @return Collection<int, NotFoundHit> */
    public function hits(): Collection
    {
        return app(Log404::class)->open();
    }

    public function ignore(int $id): void
    {
        NotFoundHit::query()->whereKey($id)->update(['ignored_at' => now()]);
    }
}
