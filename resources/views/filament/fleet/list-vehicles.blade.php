{{-- Figma A09 Fleet (394:3357). --}}
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filter by class">
            <x-drc.chip :active="$category === null" wire:click="filterCategory(null)">All classes</x-drc.chip>
            @foreach ($this->categoryChips() as $chip)
                <x-drc.chip :active="$category === $chip->value" wire:click="filterCategory('{{ $chip->value }}')">{{ $chip->label() }}</x-drc.chip>
            @endforeach
        </div>
        <div class="flex-1"></div>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filter by status">
            <x-drc.chip :active="$status === null" wire:click="filterStatus(null)">Any status</x-drc.chip>
            @foreach (\App\Filament\Resources\Vehicles\Pages\ListVehicles::STATUS_CHIPS as $value => $label)
                <x-drc.chip :active="$status === $value" wire:click="filterStatus('{{ $value }}')">{{ $label }}</x-drc.chip>
            @endforeach
        </div>
    </div>

    @php($vehicles = $this->vehicles())
    @if ($vehicles->isEmpty())
        <div class="rounded-[20px] border border-border bg-surface p-10 text-center">
            <p class="text-h4 font-semibold text-ink">No cars here yet</p>
            <p class="mt-1 text-label-m text-ink-secondary">
                {{ $category || $status ? 'No car matches these filters.' : 'Add the first car to start renting it out.' }}
            </p>
        </div>
    @else
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4" role="list">
            @foreach ($vehicles as $car)
                <li>
                    <a href="{{ \App\Filament\Resources\Vehicles\VehicleResource::getUrl('view', ['record' => $car]) }}"
                       class="drc-card group flex h-full flex-col gap-2.5 p-3" data-testid="car-{{ $car->id }}">
                        <span class="flex h-[130px] items-center justify-center overflow-hidden rounded-[14px] bg-subtle">
                            @if ($url = $car->imageUrl())
                                <img src="{{ $url }}" alt="" class="h-[114px] w-auto max-w-[90%] object-contain" loading="lazy">
                            @else
                                <x-filament::icon icon="drc-fleet" class="size-10 opacity-40" />
                            @endif
                        </span>
                        <span class="flex items-center gap-2">
                            @if ($logo = $car->vehicleClass->makeLogoUrl())
                                <img src="{{ $logo }}" alt="{{ $car->vehicleClass->make }}" class="h-[13.6px] w-auto">
                            @endif
                            <span class="min-w-0 flex-1 truncate text-h4 font-semibold text-ink">{{ $car->vehicleClass->name }}</span>
                            <x-status-badge :tone="$car->status->tone()" :label="$car->status->label()" />
                        </span>
                        <span class="text-label-m font-medium text-ink-secondary">{{ $car->plateLine() }}</span>
                        <span class="flex items-center gap-1.5 text-label-s font-medium text-ink-muted">
                            <x-filament::icon icon="drc-calendar" class="size-4 shrink-0" />
                            {{ $car->nextEventLine() ?? 'No bookings yet' }}
                        </span>
                    </a>
                    @if ($car->status === \App\Domain\Fleet\VehicleStatus::Cleaning)
                        <x-filament::button class="mt-2 w-full" icon="heroicon-o-check-circle" wire:click="markReady({{ $car->id }})" wire:loading.attr="disabled">Mark ready</x-filament::button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-filament-panels::page>
