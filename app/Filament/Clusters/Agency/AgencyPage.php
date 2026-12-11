<?php

namespace App\Filament\Clusters\Agency;

use Filament\Pages\Page;

/** Base for Agency pages: in the Agency cluster, Agency role only. */
abstract class AgencyPage extends Page
{
    protected static ?string $cluster = AgencyCluster::class;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('agency.manage') ?? false;
    }

    public function mountCanAuthorizeAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }
}
