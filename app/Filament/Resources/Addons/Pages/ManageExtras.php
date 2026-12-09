<?php

namespace App\Filament\Resources\Addons\Pages;

use App\Domain\Extras\AddonUnitStatus;
use App\Filament\Resources\Addons\AddonResource;
use App\Models\Addon;
use App\Models\AddonUnit;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Size;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

/** Figma A11 Extras & equipment: catalog cards, then the units of one extra. */
class ManageExtras extends Page
{
    protected static string $resource = AddonResource::class;

    protected string $view = 'filament.extras.manage-extras';

    protected static ?string $title = 'Extras & equipment';

    #[Url(as: 'extra')]
    public ?int $addon = null;

    /** Figma has no breadcrumb here. */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string
    {
        return 'The catalog renters see, and every unit you own.';
    }

    /** @return Collection<int, Addon> */
    public function extras(): Collection
    {
        return Addon::withCount(['units', 'units as available_count' => fn ($q) => $q->where('status', AddonUnitStatus::Available->value)])
            ->orderBy('sort')->get();
    }

    public function current(): ?Addon
    {
        return Addon::find($this->addon) ?? Addon::orderBy('sort')->first();
    }

    public function selectAddon(int $id): void
    {
        $this->addon = $id;
    }

    public function canManage(): bool
    {
        return AddonResource::canCreate();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('Add extra')->size(Size::Large)->icon('drc-arrow-right')->iconPosition(IconPosition::After)
                ->url(AddonResource::getUrl('create'))->visible(fn () => $this->canManage()),
        ];
    }

    /** @return array<int, mixed> */
    private function unitFields(): array
    {
        return [
            TextInput::make('label')->label('Unit')->required()->maxLength(40)->placeholder('Seat #7'),
            TextInput::make('kind')->label('Type')->maxLength(60)->placeholder('Rear-facing'),
            Select::make('status')->options(AddonUnitStatus::options())->required()->default('available'),
            DatePicker::make('expires_on')->label('Expires')->helperText('Car seats have a date on the label.'),
            TextInput::make('serial')->maxLength(60),
            Textarea::make('notes')->rows(2),
        ];
    }

    public function addUnitAction(): Action
    {
        return Action::make('addUnit')->label('Add unit')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalHeading(fn () => 'Add '.strtolower((string) $this->current()?->name).' unit')
            ->schema($this->unitFields())
            ->action(function (array $data): void {
                abort_unless($this->canManage() && $this->current(), 403);
                $this->current()->units()->create($data);
                Notification::make()->success()->title('Unit added')->send();
            });
    }

    public function editUnitAction(): Action
    {
        return Action::make('editUnit')->label('Edit')->link()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Edit unit')
            ->fillForm(fn (array $arguments) => AddonUnit::findOrFail($arguments['unit'])->only(['label', 'kind', 'status', 'expires_on', 'serial', 'notes']))
            ->schema($this->unitFields())
            ->action(function (array $data, array $arguments): void {
                abort_unless($this->canManage(), 403);
                AddonUnit::findOrFail($arguments['unit'])->update($data);
                Notification::make()->success()->title('Unit saved')->send();
            });
    }
}
