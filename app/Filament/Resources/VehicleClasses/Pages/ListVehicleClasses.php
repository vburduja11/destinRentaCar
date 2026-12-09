<?php

namespace App\Filament\Resources\VehicleClasses\Pages;

use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\IconPosition;

class ListVehicleClasses extends ListRecords
{
    protected static string $resource = VehicleClassResource::class;

    public function getTitle(): string
    {
        return 'Vehicle classes';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string
    {
        return 'What customers book. Rates per day are per car.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fleet')->label('Fleet')->color('gray')->url(VehicleResource::getUrl()),
            CreateAction::make()->label('Add class')->icon('drc-arrow-right')->iconPosition(IconPosition::After),
        ];
    }
}
