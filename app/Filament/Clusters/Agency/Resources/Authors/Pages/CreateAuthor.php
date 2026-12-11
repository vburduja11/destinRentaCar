<?php

namespace App\Filament\Clusters\Agency\Resources\Authors\Pages;

use App\Filament\Clusters\Agency\Resources\Authors\AuthorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAuthor extends CreateRecord
{
    protected static string $resource = AuthorResource::class;

    protected function getRedirectUrl(): string
    {
        return AuthorResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
