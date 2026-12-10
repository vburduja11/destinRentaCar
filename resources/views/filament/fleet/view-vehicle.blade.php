{{-- Figma A09b Vehicle detail (394:3702). --}}
@php
    $car = $this->car();
    $class = $car->vehicleClass;
    $money = $this->money();
    $fmt = fn (int $cents) => \App\Filament\Support\MoneyInput::format($cents, whole: true);
@endphp
<x-filament-panels::page>
    <div class="flex flex-col gap-5 @container">
        <div class="flex flex-col gap-5 @3xl:flex-row @3xl:items-start">
            <div class="flex h-[230px] w-full shrink-0 items-center justify-center overflow-hidden rounded-[14px] bg-subtle @3xl:w-[360px]">
                @if ($url = $car->imageUrl())
                    <img src="{{ $url }}" alt="{{ $car->photos->first()?->alt ?? '' }}" class="h-[214px] w-auto max-w-[94%] object-contain">
                @endif
            </div>
            <div class="flex min-w-0 flex-1 flex-col gap-2.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    @if ($logo = $class->makeLogoUrl())
                        <img src="{{ $logo }}" alt="{{ $class->make }}" class="h-[20.8px] w-auto">
                    @endif
                    <h1 class="text-h2 font-semibold text-ink">{{ $this->getTitle() }}</h1>
                    <x-status-badge :tone="$car->status->tone()" :label="$car->status->label()" />
                </div>
                <p class="text-admin-body text-ink-secondary">{{ $car->factsLine() }}</p>
                @if ($car->status === \App\Domain\Fleet\VehicleStatus::Cleaning)
                    <div class="flex flex-wrap items-center gap-3 rounded-[14px] bg-warning-bg px-4 py-3">
                        <p class="flex-1 text-admin-body text-ink">Cleaned and checked? Put it back in the fleet.</p>
                        <x-filament::button size="lg" icon="heroicon-o-check-circle" wire:click="markReady" wire:loading.attr="disabled">Mark ready</x-filament::button>
                    </div>
                @endif
                @if ($this->canManage())
                    <div class="flex flex-wrap items-center gap-2">
                        {{ $this->blockDatesAction }}
                        {{ $this->addCostAction }}
                        {{ $this->editCarAction }}
                    </div>
                @endif
            </div>
        </div>

        <section class="drc-card flex flex-col gap-3 p-5" aria-labelledby="money-heading">
            <div class="flex items-center gap-2">
                <h2 id="money-heading" class="flex-1 text-h4 font-semibold text-ink">Money from this car · {{ $money['year'] }} so far</h2>
                <span class="text-label-s font-medium text-ink-muted">{{ $money['period'] }}</span>
            </div>
            <dl class="grid grid-cols-2 gap-3 @3xl:grid-cols-5">
                @foreach ([
                    ['Earned', $fmt($money['earned']), 'bg-brand-soft text-gulf-deep'],
                    ['Costs', $fmt($money['costs']), 'bg-error-bg text-error'],
                    ['Net', ($money['net'] < 0 ? '−' : '').$fmt(abs($money['net'])), 'bg-brand-soft text-ink'],
                    ['Days rented', $money['days'], 'bg-info-bg text-info'],
                    ['Utilisation', $money['utilisation'].'%', 'bg-subtle text-ink'],
                ] as [$label, $value, $tone])
                    <div class="flex flex-col-reverse gap-1 rounded-2xl p-4 {{ $tone }}">
                        <dt class="text-label-s font-medium text-ink-secondary">{{ $label }}</dt>
                        <dd class="text-price-m font-semibold">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <div class="flex gap-[22px] overflow-x-auto border-b border-border px-1" role="tablist" aria-label="Car records">
            @foreach (\App\Filament\Resources\Vehicles\Pages\ViewVehicle::TABS as $key => $label)
                <button type="button" role="tab" wire:click="selectTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class(['shrink-0 border-b-[3px] py-2.5 text-label-m font-medium', 'border-ink text-ink' => $tab === $key, 'border-transparent text-ink-secondary hover:text-ink' => $tab !== $key])>{{ $label }}</button>
            @endforeach
        </div>

        <div role="tabpanel">
            @switch($tab)
                @case('costs')
                    @include('filament.fleet.partials.vehicle-costs', ['costs' => $car->costs()->with('creator')->get()])
                    @break
                @case('blocks')
                    @include('filament.fleet.partials.vehicle-blocks', ['blocks' => $car->blocks()->with('creator')->get()])
                    @break
                @case('photos')
                    <div class="flex flex-col gap-4">
                        @if ($this->canManage())<div>{{ $this->addPhotoAction }}</div>@endif
                        @if ($car->photos->isEmpty())
                            <x-drc.empty>No photos of this car yet. The class photo is shown instead.</x-drc.empty>
                        @else
                            <ul class="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-4" role="list">
                                @foreach ($car->photos as $photo)
                                    <li class="overflow-hidden rounded-[14px] bg-subtle"><img src="{{ \App\Models\VehicleClass::urlFor($photo->path) }}" alt="{{ $photo->alt ?? '' }}" class="aspect-[4/3] w-full object-cover" loading="lazy"></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    @break
                @case('inspections')
                    @include('filament.fleet.partials.vehicle-inspections', ['inspections' => \App\Models\Inspection::query()->with(['reservation', 'staff'])->where('vehicle_id', $car->id)->latest('completed_at')->latest('id')->get()])
                    @break
                @case('damage')
                    @include('filament.fleet.partials.vehicle-damage', ['damages' => \App\Models\InspectionDamage::query()->with('inspection.reservation')->whereNull('carried_from_id')
                        ->whereHas('inspection', fn ($q) => $q->where('vehicle_id', $car->id))->latest('id')->get()])
                    @break
                @default
                    @include('filament.fleet.partials.vehicle-bookings', ['bookings' => $car->reservations()->with('customer')->whereNot('status', \App\Domain\Reservations\ReservationStatus::Cancelled)->latest('pickup_at')->get()])
            @endswitch
        </div>
    </div>
</x-filament-panels::page>
