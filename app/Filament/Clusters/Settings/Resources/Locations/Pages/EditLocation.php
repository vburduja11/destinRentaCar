<?php

namespace App\Filament\Clusters\Settings\Resources\Locations\Pages;

use App\Filament\Clusters\Settings\Resources\Locations\LocationResource;
use Filament\Resources\Pages\EditRecord;

class EditLocation extends EditRecord
{
    protected static string $resource = LocationResource::class;

    protected function getRedirectUrl(): string
    {
        return LocationResource::getUrl();
    }
}
