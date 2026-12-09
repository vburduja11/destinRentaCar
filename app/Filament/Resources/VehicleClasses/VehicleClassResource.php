<?php

namespace App\Filament\Resources\VehicleClasses;

use App\Domain\Fleet\VehicleCategory;
use App\Domain\Fleet\WebpImageStore;
use App\Filament\Resources\VehicleClasses\Pages\CreateVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\EditVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\ListVehicleClasses;
use App\Filament\Support\MoneyInput;
use App\Models\VehicleClass;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** Vehicle classes: rates, deposit, seats, photo, online on/off (spec §5.9, Notion I4). */
class VehicleClassResource extends Resource
{
    protected static ?string $model = VehicleClass::class;

    protected static string|BackedEnum|null $navigationIcon = 'drc-vehicle-classes';

    protected static string|BackedEnum|null $activeNavigationIcon = 'drc-vehicle-classes-active';

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?string $navigationLabel = 'Vehicle classes';

    protected static ?string $pluralModelLabel = 'vehicle classes';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Class')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create' ? $set('slug', str($state)->slug()->toString()) : null),
                TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)->helperText('Used in the website address.'),
                TextInput::make('make')->label('Maker')->maxLength(40)->helperText('Shows the maker logo in front of the name.'),
                Select::make('category')->options(VehicleCategory::options())->required(),
                Toggle::make('or_similar')->label('Show "or Similar" after the name')->default(true),
                Textarea::make('description')->rows(3)->columnSpanFull(),
            ]),
            Section::make('Price')->columns(3)->schema([
                MoneyInput::make('daily_rate_cents')->label('Rate per day')->required(),
                MoneyInput::make('weekly_rate_cents')->label('Rate per week')->helperText('Empty = 7 × the rate per day.'),
                MoneyInput::make('deposit_cents')->label('Deposit hold')->helperText('Empty = the rule 4 deposit.'),
                TextInput::make('min_driver_age')->label('Minimum driver age')->numeric()->minValue(18)->maxValue(99)->helperText('Empty = rule 1.'),
            ]),
            Section::make('Facts')->columns(4)->schema([
                TextInput::make('seats')->numeric()->minValue(1)->maxValue(20),
                TextInput::make('bags')->numeric()->minValue(0)->maxValue(20),
                TextInput::make('doors')->numeric()->minValue(0)->maxValue(6),
                Select::make('fuel_type')->label('Fuel')->options(['Gas' => 'Gas', 'Diesel' => 'Diesel', 'Hybrid' => 'Hybrid', 'Electric' => 'Electric']),
            ]),
            Section::make('Photo and visibility')->columns(3)->schema([
                FileUpload::make('image_path')->label('Photo')->image()->disk('public')->directory('fleet')->columnSpanFull()
                    ->helperText('Drag a photo here or browse. It is saved as WebP.')
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => app(WebpImageStore::class)->store($file, 'fleet')),
                Toggle::make('is_active')->label('In use')->default(true),
                Toggle::make('shown_online')->label('Shown on the website')->default(true),
                TextInput::make('sort')->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')->paginated(false)
            ->columns([
                ImageColumn::make('photo')->label('')->state(fn (VehicleClass $r) => $r->imageUrl())->imageHeight(40)
                    ->extraImgAttributes(fn (VehicleClass $r) => ['alt' => $r->displayName()]),
                TextColumn::make('name')->label('Class')->formatStateUsing(fn (VehicleClass $r) => $r->displayName())->searchable()->weight('medium'),
                TextColumn::make('category')->formatStateUsing(fn (VehicleCategory $state) => $state->label()),
                TextColumn::make('daily_rate_cents')->label('Per day')->formatStateUsing(fn (?int $state) => MoneyInput::format($state)),
                TextColumn::make('deposit_cents')->label('Deposit')->formatStateUsing(fn (?int $state) => MoneyInput::format($state))->placeholder('Rule 4 deposit'),
                TextColumn::make('seats')->placeholder('—'),
                TextColumn::make('vehicles_count')->label('Cars')->counts('vehicles'),
                ToggleColumn::make('shown_online')->label('Online')->disabled(fn () => ! static::canCreate()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicleClasses::route('/'),
            'create' => CreateVehicleClass::route('/create'),
            'edit' => EditVehicleClass::route('/{record}/edit'),
        ];
    }
}
