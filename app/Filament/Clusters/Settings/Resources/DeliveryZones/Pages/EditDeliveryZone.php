<?php

namespace App\Filament\Clusters\Settings\Resources\DeliveryZones\Pages;

use App\Filament\Clusters\Settings\Resources\DeliveryZones\DeliveryZoneResource;
use App\Models\DeliveryZone;
use Filament\Resources\Pages\EditRecord;

class EditDeliveryZone extends EditRecord
{
    protected static string $resource = DeliveryZoneResource::class;

    protected function afterSave(): void
    {
        /** @var DeliveryZone $zone */
        $zone = $this->getRecord();
        DeliveryZoneResource::syncZips($zone, $this->data['zip_list'] ?? null);
    }

    protected function getRedirectUrl(): string
    {
        return DeliveryZoneResource::getUrl();
    }
}
