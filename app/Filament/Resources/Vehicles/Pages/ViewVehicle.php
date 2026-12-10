<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\Actions\AddVehicleCost;
use App\Domain\Fleet\Actions\BlockVehicleDates;
use App\Domain\Fleet\CarReady;
use App\Domain\Fleet\VehicleCostType;
use App\Domain\Fleet\VehicleMoney;
use App\Domain\Fleet\WebpImageStore;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Size;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Figma A09b Vehicle detail. */
class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.fleet.view-vehicle';

    public const TABS = ['bookings' => 'Bookings', 'costs' => 'Costs', 'blocks' => 'Blocks', 'photos' => 'Photos', 'inspections' => 'Inspections', 'damage' => 'Damage history'];

    #[Url]
    public string $tab = 'bookings';

    public function getHeader(): View
    {
        return view('filament.fleet.back-link', ['url' => VehicleResource::getUrl(), 'label' => 'Fleet']);
    }

    public function getTitle(): string
    {
        return $this->car()->label();
    }

    public function car(): Vehicle
    {
        /** @var Vehicle */
        return $this->getRecord();
    }

    public function selectTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'bookings';
    }

    /** @return array<string, mixed> */
    public function money(): array
    {
        return app(VehicleMoney::class)->forYear($this->car());
    }

    public function canManage(): bool
    {
        return VehicleResource::canEdit($this->car());
    }

    public function blockDatesAction(): Action
    {
        return Action::make('blockDates')->label('Block dates')->color('gray')->size(Size::Large)
            ->icon('drc-arrow-right-ink')->iconPosition(IconPosition::After)
            ->visible(fn () => $this->canManage())
            ->modalHeading('Block dates')->modalDescription('The car can\'t be rented during this time. Times are Central Time.')
            ->modalSubmitActionLabel('Block these dates')
            ->schema([
                DateTimePicker::make('starts_at')->label('From')->required()->seconds(false)->timezone(LocalTime::zone()),
                DateTimePicker::make('ends_at')->label('Until')->required()->seconds(false)->timezone(LocalTime::zone())->after('starts_at'),
                TextInput::make('reason')->required()->maxLength(120)->placeholder('Oil change'),
            ])
            ->action(function (array $data): void {
                /** @var User $user */
                $user = auth()->user();
                app(BlockVehicleDates::class)->handle($user, $this->car(), Carbon::parse($data['starts_at'], 'UTC'), Carbon::parse($data['ends_at'], 'UTC'), $data['reason']);
                Notification::make()->success()->title('Dates blocked')->send();
            });
    }

    public function addCostAction(): Action
    {
        return Action::make('addCost')->label('Add cost')->color('gray')->size(Size::Large)
            ->icon('drc-arrow-right-ink')->iconPosition(IconPosition::After)
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add cost')->modalSubmitActionLabel('Save cost')
            ->schema([
                Select::make('type')->options(VehicleCostType::options())->required()->default('service'),
                TextInput::make('amount')->label('Amount')->prefix('$')->numeric()->minValue(0.01)->step('0.01')->required(),
                DatePicker::make('incurred_on')->label('Date')->required()->default(fn () => LocalTime::now()->toDateString()),
                TextInput::make('vendor')->maxLength(120),
                Textarea::make('notes')->rows(2),
            ])
            ->action(function (array $data): void {
                /** @var User $user */
                $user = auth()->user();
                app(AddVehicleCost::class)->handle($user, $this->car(), VehicleCostType::from($data['type']), (int) MoneyInput::toCents($data['amount']), $data['incurred_on'], $data['vendor'] ?? null, $data['notes'] ?? null);
                Notification::make()->success()->title('Cost saved')->send();
            });
    }

    public function addPhotoAction(): Action
    {
        return Action::make('addPhoto')->label('Add photo')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add photo')->modalDescription('Drag a photo here or browse. It is saved as WebP.')
            ->schema([
                FileUpload::make('photo')->label('Photo')->image()->required()->disk('public')->directory('fleet')
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => app(WebpImageStore::class)->store($file, 'fleet')),
                TextInput::make('alt')->label('Describe the photo')->maxLength(160)->placeholder('Front left, in the lot'),
            ])
            ->action(function (array $data): void {
                $photo = is_array($data['photo']) ? reset($data['photo']) : $data['photo'];
                $this->car()->photos()->create(['path' => $photo, 'alt' => $data['alt'] ?? null, 'is_primary' => ! $this->car()->photos()->exists()]);
                Notification::make()->success()->title('Photo added')->send();
            });
    }

    public function editCarAction(): Action
    {
        return Action::make('editCar')->label('Edit car')->link()->size(Size::Large)
            ->url(fn () => VehicleResource::getUrl('edit', ['record' => $this->car()]))
            ->visible(fn () => $this->canManage());
    }

    public function markReady(): void
    {
        $car = $this->car();
        try {
            app(CarReady::class)->mark($car, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not marked ready')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title($car->label().' is ready')->send();
    }
}
