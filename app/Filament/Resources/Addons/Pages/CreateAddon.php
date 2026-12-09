<?php

namespace App\Filament\Resources\Addons\Pages;

use App\Filament\Resources\Addons\AddonResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAddon extends CreateRecord
{
    protected static string $resource = AddonResource::class;

    protected static ?string $title = 'Add extra';

    protected function getRedirectUrl(): string
    {
        return AddonResource::getUrl('index', ['extra' => $this->getRecord()->getKey()]);
    }
}
