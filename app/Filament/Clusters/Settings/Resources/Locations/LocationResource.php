<?php

namespace App\Filament\Clusters\Settings\Resources\Locations;

use App\Domain\Delivery\LocationFeeType;
use App\Domain\Delivery\LocationType;
use App\Filament\Clusters\Settings\Resources\Locations\Pages\CreateLocation;
use App\Filament\Clusters\Settings\Resources\Locations\Pages\EditLocation;
use App\Filament\Clusters\Settings\Resources\Locations\Pages\ListLocations;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\MoneyInput;
use App\Models\Location;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;

/** Places customers pick up and return (rule 15): office and the three airports, no hotels. */
class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Places';

    protected static ?string $modelLabel = 'place';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Place')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                Select::make('type')->options(LocationType::options())->required(),
                TextInput::make('code')->maxLength(20)->unique(ignoreRecord: true)->helperText('Matches rule 15 "Places offered".'),
                Toggle::make('is_active')->label('Offered')->default(true),
            ]),
            Section::make('Address')->columns(3)->schema([
                TextInput::make('address_line1')->label('Street')->columnSpan(2)->maxLength(120),
                TextInput::make('address_line2')->label('Suite or gate')->maxLength(120),
                TextInput::make('city')->maxLength(80),
                TextInput::make('state')->default('FL')->disabled()->dehydrated()->helperText('Florida only.'),
                TextInput::make('zip')->label('ZIP')->length(5)->regex('/^3[2-4]\d{3}$/')->validationMessages(['regex' => 'Use a Florida ZIP code.']),
                Textarea::make('instructions')->label('Meeting instructions')->rows(3)->columnSpanFull(),
                TextInput::make('drive_miles')->label('Miles from our office')->numeric()->minValue(0)->maxValue(500)->helperText('Shown on the website page for this place.'),
                TextInput::make('drive_minutes')->label('Drive time from our office')->numeric()->minValue(0)->maxValue(600)->suffix('minutes'),
            ]),
            Section::make('Fee')->description('Empty airport fee = the rule 15 airport fee.')->columns(3)->schema([
                Select::make('fee_type')->label('Fee')->options(LocationFeeType::options())->required(),
                MoneyInput::make('delivery_fee_cents')->label('Delivery fee'),
                MoneyInput::make('collection_fee_cents')->label('Collection fee'),
                TextInput::make('sort')->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Place')->weight('medium')->description(fn (Location $r) => collect([$r->address_line1, $r->city])->filter()->implode(', ') ?: null),
                TextColumn::make('type')->formatStateUsing(fn (LocationType $state) => $state->label()),
                ViewColumn::make('fee')->label('Fee')->view('filament.places.fee-column'),
                TextColumn::make('is_active')->label('Offered')->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'create' => CreateLocation::route('/create'),
            'edit' => EditLocation::route('/{record}/edit'),
        ];
    }
}
