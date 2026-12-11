<?php

namespace App\Filament\Clusters\Agency;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

/**
 * SEO phase 2 · Agency: SEO, marketing and technical. Only the Agency role (above the owner) sees it; the owner
 * keeps operations. Every page in it answers 403 to Owner, Manager and Counter staff.
 */
class AgencyCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Agency';

    protected static ?string $navigationLabel = 'Agency';

    protected static ?string $slug = 'agency';

    protected static ?int $navigationSort = 200;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('agency.manage') ?? false;
    }
}
