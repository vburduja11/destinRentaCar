<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\CarReady;
use App\Domain\Fleet\FleetSummary;
use App\Domain\Fleet\VehicleCategory;
use App\Domain\Fleet\VehicleStatus;
use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Size;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Figma A09: card grid with class chips and status chips. */
class ListVehicles extends Page
{
    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.fleet.list-vehicles';

    protected static ?string $title = 'Fleet';

    #[Url(as: 'class')]
    public ?string $category = null;

    #[Url]
    public ?string $status = null;

    /** Status chips from Figma, in order. */
    public const STATUS_CHIPS = ['available' => 'Ready', 'rented' => 'Out', 'maintenance' => 'Maintenance'];

    /** Figma has no breadcrumb here. */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string
    {
        return app(FleetSummary::class)->line();
    }

    public function filterCategory(?string $category): void
    {
        $this->category = VehicleCategory::tryFrom((string) $category)?->value;
    }

    public function filterStatus(?string $status): void
    {
        $this->status = VehicleStatus::tryFrom((string) $status)?->value;
    }

    /** @return Collection<int, Vehicle> */
    public function vehicles(): Collection
    {
        return Vehicle::query()
            ->with(['vehicleClass', 'photos'])
            ->when($this->category, fn ($q) => $q->whereHas('vehicleClass', fn ($c) => $c->where('category', $this->category)))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->get()
            ->sortBy(fn (Vehicle $v) => [$v->vehicleClass->sort, (int) preg_replace('/\D/', '', $v->unit_number)])
            ->values();
    }

    /**
     * Figma chips, then Cargo vans and Pontoon boats (not in Figma) once the fleet has one.
     *
     * @return list<VehicleCategory>
     */
    public function categoryChips(): array
    {
        $figma = [VehicleCategory::Suv, VehicleCategory::Minivan, VehicleCategory::Sport, VehicleCategory::Sedan, VehicleCategory::PassengerVan, VehicleCategory::GolfCar];
        $inFleet = VehicleClass::whereHas('vehicles')->distinct()->pluck('category')->map(fn (VehicleCategory $c) => $c->value)->all();
        $extra = array_values(array_filter([VehicleCategory::CargoVan, VehicleCategory::PontoonBoat], fn (VehicleCategory $c) => in_array($c->value, $inFleet, true)));

        return [...$figma, ...$extra];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('classes')->label('Vehicle classes')->color('gray')->size(Size::Large)
                ->url(VehicleClassResource::getUrl()),
            Action::make('create')->label('Add car')->size(Size::Large)
                ->icon('drc-arrow-right')->iconPosition(IconPosition::After)
                ->url(VehicleResource::getUrl('create'))
                ->visible(fn () => VehicleResource::canCreate()),
        ];
    }

    public function markReady(int $vehicleId): void
    {
        $car = Vehicle::query()->findOrFail($vehicleId);
        try {
            app(CarReady::class)->mark($car, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not marked ready')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title($car->label().' is ready')->send();
    }
}
