<?php

namespace App\Filament\Clusters\Settings;

use BackedEnum;
use Filament\Clusters\Cluster;

/** Settings cluster: Owner and Manager only (Notion I4). */
class SettingsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = 'drc-settings';

    protected static string|BackedEnum|null $activeNavigationIcon = 'drc-settings-active';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 100;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }
}
