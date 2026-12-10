<?php

namespace App\Filament\Resources\Vehicles\Schemas;

use App\Domain\Fleet\VehicleStatus;
use App\Filament\Support\MoneyInput;
use App\Models\VehicleClass;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VehicleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Car')->columns(2)->schema([
                Select::make('vehicle_class_id')->label('Class')->required()
                    ->options(fn () => VehicleClass::orderBy('sort')->get()->mapWithKeys(fn (VehicleClass $c) => [$c->id => $c->displayName()])),
                TextInput::make('unit_number')->label('Fleet number (internal, not shown)')->required()->maxLength(40)
                    ->unique(ignoreRecord: true)->placeholder('3')
                    ->helperText('The number on the paper form and the key tag.'),
                Select::make('status')->options(VehicleStatus::options())->required()->default(VehicleStatus::Available->value),
                TextInput::make('odometer')->label('Miles')->numeric()->minValue(0)->suffix('miles'),
            ]),
            Section::make('Registration')->columns(3)->schema([
                TextInput::make('plate')->maxLength(12),
                TextInput::make('plate_state')->label('Plate state')->default('FL')->length(2),
                TextInput::make('vin')->label('VIN')->length(17)->unique(ignoreRecord: true),
                TextInput::make('year')->numeric()->minValue(1990)->maxValue((int) date('Y') + 1),
                TextInput::make('make')->maxLength(40),
                TextInput::make('model')->maxLength(60),
                TextInput::make('trim')->maxLength(60),
                TextInput::make('color')->maxLength(40),
                Select::make('body_type')->label('Body type')->helperText('Picks the damage diagram for inspections.')
                    ->options(['sedan' => 'Sedan', 'coupe' => 'Coupe', 'suv' => 'SUV', 'minivan' => 'Minivan', 'van' => 'Van', 'golf_car' => 'Golf car']),
            ]),
            Section::make('Details')->columns(3)->schema([
                TextInput::make('seats')->numeric()->minValue(1)->maxValue(20),
                Select::make('fuel_type')->label('Fuel')->options(['Gas' => 'Gas', 'Diesel' => 'Diesel', 'Hybrid' => 'Hybrid', 'Electric' => 'Electric']),
                TextInput::make('tank_gallons')->label('Tank size')->numeric()->suffix('gal'),
                TextInput::make('max_payload_lbs')->label('Max payload')->numeric()->suffix('lbs'),
                MoneyInput::make('daily_rate_override_cents')->label('Own rate per day')->helperText('Empty = the class rate.'),
                DatePicker::make('acquired_on')->label('Bought on'),
                MoneyInput::make('acquisition_cost_cents')->label('Bought for'),
                Textarea::make('notes')->columnSpanFull()->rows(3),
            ]),
        ]);
    }
}
