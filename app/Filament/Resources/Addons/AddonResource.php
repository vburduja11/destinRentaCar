<?php

namespace App\Filament\Resources\Addons;

use App\Filament\Resources\Addons\Pages\CreateAddon;
use App\Filament\Resources\Addons\Pages\EditAddon;
use App\Filament\Resources\Addons\Pages\ManageExtras;
use App\Filament\Support\MoneyInput;
use App\Models\Addon;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use UnitEnum;

/** Extras & equipment (Figma A11). How prices add up is rule 14. */
class AddonResource extends Resource
{
    protected static ?string $model = Addon::class;

    protected static string|BackedEnum|null $navigationIcon = 'drc-extras';

    protected static string|BackedEnum|null $activeNavigationIcon = 'drc-extras-active';

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?string $navigationLabel = 'Extras';

    protected static ?string $modelLabel = 'extra';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public const ICONS = ['child-seat' => 'Child seat', 'beach-chair' => 'Beach chair', 'cooler' => 'Cooler', 'umbrella' => 'Umbrella'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Extra')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create' ? $set('slug', str($state)->slug()->toString()) : null),
                TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true),
                Select::make('icon')->options(self::ICONS),
                Textarea::make('description')->rows(3)->columnSpanFull(),
            ]),
            Section::make('Price')->description('Empty = no price shown yet. Per day or per trip is rule 14 in Business rules.')->columns(3)->schema([
                MoneyInput::make('price_cents')->label('Price'),
                MoneyInput::make('max_charge_cents')->label('Most per rental'),
                TextInput::make('max_per_reservation')->label('Most per booking')->numeric()->minValue(1)->maxValue(20),
            ]),
            Section::make('Stock and visibility')->columns(4)->schema([
                Toggle::make('tracks_units')->label('Count each unit')->default(true)->helperText('Off for services with no stock.'),
                Toggle::make('taxable')->default(true),
                Toggle::make('shown_online')->label('Shown on the website')->default(true),
                Toggle::make('is_active')->label('In use')->default(true),
                TextInput::make('sort')->numeric()->default(0),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExtras::route('/'),
            'create' => CreateAddon::route('/create'),
            'edit' => EditAddon::route('/{record}/edit'),
        ];
    }
}
