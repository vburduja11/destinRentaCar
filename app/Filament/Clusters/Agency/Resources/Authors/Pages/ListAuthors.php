<?php

namespace App\Filament\Clusters\Agency\Resources\Authors\Pages;

use App\Filament\Clusters\Agency\Resources\Authors\AuthorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAuthors extends ListRecords
{
    protected static string $resource = AuthorResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
