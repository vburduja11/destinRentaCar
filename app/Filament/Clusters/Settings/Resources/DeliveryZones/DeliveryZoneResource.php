<?php

namespace App\Filament\Clusters\Settings\Resources\DeliveryZones;

use App\Filament\Clusters\Settings\Resources\DeliveryZones\Pages\CreateDeliveryZone;
use App\Filament\Clusters\Settings\Resources\DeliveryZones\Pages\EditDeliveryZone;
use App\Filament\Clusters\Settings\Resources\DeliveryZones\Pages\ListDeliveryZones;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\MoneyInput;
use App\Models\DeliveryZone;
use App\Models\DeliveryZoneZip;
use App\Models\ZipCode;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Delivery rings by miles from the office, plus ZIPs staff force into a ring (Notion I2). Fees: rule 15, empty until set. */
class DeliveryZoneResource extends Resource
{
    protected static ?string $model = DeliveryZone::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Delivery zones';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    /** @return list<string> */
    public static function parseZips(?string $list): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $list))->filter()->map(fn ($z) => trim($z))->unique()->values()->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ring')->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(60)->placeholder('Zone 1'),
                TextInput::make('min_miles')->label('From')->numeric()->minValue(0)->suffix('miles')->required(),
                TextInput::make('max_miles')->label('Up to')->numeric()->suffix('miles')->required()->gt('min_miles'),
                Toggle::make('is_active')->label('In use')->default(true),
            ]),
            Section::make('Fees')->description('Empty = not set yet.')->columns(3)->schema([
                MoneyInput::make('delivery_fee_cents')->label('Delivery'),
                MoneyInput::make('collection_fee_cents')->label('Collection'),
                MoneyInput::make('after_hours_fee_cents')->label('After hours'),
            ]),
            Section::make('ZIP codes always in this zone')->schema([
                Textarea::make('zip_list')->label('ZIP codes')->rows(3)->dehydrated(false)
                    ->helperText('Separate with commas or new lines. Florida ZIPs only, each in one zone.')
                    ->afterStateHydrated(fn (Textarea $component, ?DeliveryZone $record) => $component->state($record?->zips()->orderBy('zip')->pluck('zip')->implode(', ')))
                    ->rules([fn (?DeliveryZone $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        $zips = self::parseZips($value);
                        $bad = array_values(array_filter($zips, fn ($z) => ! preg_match('/^\d{5}$/', $z)));
                        $unknown = array_diff(array_diff($zips, $bad), ZipCode::whereIn('zip', $zips)->pluck('zip')->all());
                        if ($bad || $unknown) {
                            $fail('Not a Florida ZIP code: '.implode(', ', [...$bad, ...$unknown]).'.');

                            return;
                        }
                        $taken = DeliveryZoneZip::whereIn('zip', $zips)->when($record, fn ($q) => $q->where('delivery_zone_id', '!=', $record->id))->pluck('zip')->all();
                        if ($taken) {
                            $fail('Already in another zone: '.implode(', ', $taken).'.');
                        }
                    }]),
            ]),
        ]);
    }

    public static function syncZips(DeliveryZone $zone, ?string $list): void
    {
        $zips = self::parseZips($list);
        $zone->zips()->whereNotIn('zip', $zips)->delete();
        foreach ($zips as $zip) {
            $zone->zips()->firstOrCreate(['zip' => $zip]);
        }
    }

    public static function table(Table $table): Table
    {
        $money = fn (?int $state) => MoneyInput::format($state);

        return $table->defaultSort('min_miles')->paginated(false)
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('ring')->label('Miles from office')->state(fn (DeliveryZone $r) => (float) $r->min_miles.'–'.(float) $r->max_miles),
                TextColumn::make('delivery_fee_cents')->label('Delivery')->formatStateUsing($money)->placeholder('Not set'),
                TextColumn::make('collection_fee_cents')->label('Collection')->formatStateUsing($money)->placeholder('Not set'),
                TextColumn::make('zips_count')->label('Forced ZIPs')->counts('zips'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryZones::route('/'),
            'create' => CreateDeliveryZone::route('/create'),
            'edit' => EditDeliveryZone::route('/{record}/edit'),
        ];
    }
}
