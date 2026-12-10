{{-- Step 2 · Vehicle (Figma 311:1422, mobile 320:1638): search bar, type chips, class cards. --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $results = $this->results;
    $tripErrors = $this->tripErrors;
    $days = \App\Domain\Reservations\RentalDays::between(LocalTime::toUtc($pickupAt), LocalTime::toUtc($returnAt));
    $shown = $this->shown();
    $filters = $this->filterOptions();
    $filtering = $maxPrice !== '' || $seats !== '' || $features !== '';
    $chip = fn (bool $on) => 'drc-press h-10 shrink-0 rounded-full px-4 text-label-s font-medium transition-colors duration-quick motion-reduce:transition-none '.($on ? 'bg-ink text-white' : 'border border-border bg-surface text-ink hover:bg-subtle');
    $free = $shown->filter(fn ($r) => $r['free'] > 0);
    $sorted = $shown->sortBy(fn ($r) => [$r['free'] > 0 ? 0 : 1, $r['class']->slug === $preferred ? 0 : 1])->values();
@endphp
<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1.5">
            <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Step {{ $stepNumber }} of 8 · Vehicle</p>
            <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">Choose your ride</h1>
            @if ($tripErrors === [])
                <p class="text-body-s text-ink-secondary">{{ $free->count() }} vehicle {{ str('class')->plural($free->count()) }} free for {{ LocalTime::format(LocalTime::toUtc($pickupAt), 'M j') }} to {{ LocalTime::format(LocalTime::toUtc($returnAt), 'M j') }} · {{ $days }} {{ str('day')->plural($days) }}</p>
            @endif
        </div>
        <label class="relative flex h-10 items-center gap-1.5 rounded-full border border-border bg-surface pl-3.5 pr-9 text-label-s font-medium text-ink">
            <span class="sr-only">Sort</span>
            <select wire:model.live="sort" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Sort cars">
                <option value="price">Price, low to high</option>
                <option value="price_desc">Price, high to low</option>
                <option value="seats">Most seats</option>
            </select>
            Sort: {{ ['price' => 'Price, low to high', 'price_desc' => 'Price, high to low', 'seats' => 'Most seats'][$sort] ?? '' }}
            <x-site-chevron-right class="pointer-events-none absolute right-3 size-4 rotate-90" aria-hidden="true" />
        </label>
    </div>

    @include('livewire.booking.parts.search-bar')

    @if ($categories !== [])
        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-wrap lg:px-0" role="group" aria-label="Car type">
            <button type="button" wire:click="$set('type', '')" aria-pressed="{{ $type === '' ? 'true' : 'false' }}" class="drc-press h-10 shrink-0 rounded-full px-4 text-label-s font-medium transition-colors duration-quick {{ $type === '' ? 'bg-ink text-white' : 'border border-border bg-surface text-ink hover:bg-subtle' }}">All</button>
            @foreach ($categories as $category)
                @php $sample = $results->first(fn ($r) => $r['class']->category === $category && $r['class']->imageUrl()); @endphp
                <button type="button" wire:click="$set('type', '{{ $category->value }}')" aria-pressed="{{ $type === $category->value ? 'true' : 'false' }}" class="drc-press flex h-10 shrink-0 items-center gap-2 rounded-full pl-1 pr-4 text-label-s font-medium transition-colors duration-quick {{ $type === $category->value ? 'bg-ink text-white' : 'border border-border bg-surface text-ink hover:bg-subtle' }}">
                    @if ($sample)<img src="{{ $sample['class']->imageUrl() }}" alt="" width="32" height="32" class="size-8 rounded-full object-cover">@else<span class="w-2"></span>@endif
                    {{ $category->label() }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Filters (QA BUG-13): only the ones that narrow this fleet; kept in the address so a search can be shared. --}}
    @if ($tripErrors === [] && ($filters['price'] !== [] || $filters['seats'] !== [] || $filters['features'] !== []))
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter cars">
            @if ($filters['price'] !== [])
                <label class="relative flex h-10 items-center rounded-full border border-border bg-surface pl-3.5 pr-9 text-label-s font-medium text-ink">
                    <span class="sr-only">Price per day</span>
                    <select wire:model.live="maxPrice" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Price per day">
                        <option value="">Any price</option>
                        @foreach ($filters['price'] as $cents => $label)<option value="{{ $cents }}">{{ $label }}</option>@endforeach
                    </select>
                    {{ $filters['price'][(int) $maxPrice] ?? 'Any price' }}
                    <x-site-chevron-right class="pointer-events-none absolute right-3 size-4 rotate-90" aria-hidden="true" />
                </label>
            @endif
            @if ($filters['seats'] !== [])
                <label class="relative flex h-10 items-center rounded-full border border-border bg-surface pl-3.5 pr-9 text-label-s font-medium text-ink">
                    <span class="sr-only">Seats</span>
                    <select wire:model.live="seats" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Seats">
                        <option value="">Any seats</option>
                        @foreach ($filters['seats'] as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach
                    </select>
                    {{ $filters['seats'][(int) $seats] ?? 'Any seats' }}
                    <x-site-chevron-right class="pointer-events-none absolute right-3 size-4 rotate-90" aria-hidden="true" />
                </label>
            @endif
            @foreach ($filters['features'] as $key => $label)
                @php $on = in_array($key, explode(',', $features), true); @endphp
                <button type="button" wire:click="toggleFeature('{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}" class="{{ $chip($on) }}">{{ $label }}</button>
            @endforeach
            @if ($filtering)
                <button type="button" wire:click="clearFilters" class="h-10 px-2 text-label-s font-medium text-gulf-deep underline underline-offset-2">Clear filters</button>
            @endif
        </div>
    @endif

    <p class="text-caption font-medium text-ink-secondary">You book a class. The exact model is assigned at pickup.</p>
    @error('hold')<p class="drc-error flex gap-2 rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert"><x-site-clock class="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />{{ $message }}</p>@enderror

    <ul class="grid gap-4 sm:grid-cols-2 lg:gap-5" wire:loading.class="opacity-60" wire:target="sort,type,maxPrice,seats,features,toggleFeature,clearFilters,pickupAt,returnAt,pickupPlace,returnPlace,zip">
        @foreach ($sorted as $i => $row)
            @php $c = $row['class']; $isChosen = $chosen === $c->slug; $isFree = $row['free'] > 0; @endphp
            <li wire:key="class-{{ $c->id }}" class="drc-step-in" style="animation-delay: {{ min($i, 5) * 60 }}ms">
                <article class="drc-car-card drc-selectable group/card relative flex h-full flex-col overflow-hidden rounded-[24px] border-[1.5px] bg-surface shadow-sm {{ $isChosen ? 'border-gulf shadow-[0_0_0_4px_rgb(0_209_168/0.15)]' : 'border-transparent' }}">
                    {{-- A booked car: only the photo fades, so the text keeps AA contrast; the "Booked" badge says why. --}}
                    <div @class(['relative h-[172px] bg-gradient-to-b from-subtle to-brand-soft/40 lg:h-[180px]', '[&_img]:opacity-50 [&_img]:grayscale' => ! $isFree])>
                        @if ($c->photoPath())<x-site::photo :path="$c->photoPath()" :alt="$c->photoAlt()" width="695" height="443" :loading="$i < 2 ? 'eager' : 'lazy'" :fetchpriority="$i === 0 ? 'high' : 'auto'" class="drc-car-photo absolute inset-x-6 top-4 h-[calc(100%-16px)] w-[calc(100%-48px)] rounded-t-xl object-cover" />@elseif ($c->imageUrl())<img src="{{ $c->imageUrl() }}" alt="{{ $c->photoAlt() }}" width="695" height="443" loading="lazy" class="drc-car-photo absolute inset-x-6 top-4 h-[calc(100%-16px)] w-[calc(100%-48px)] rounded-t-xl object-cover">@endif
                        <p class="absolute left-4 top-3.5 rounded-full bg-surface/90 px-2.5 py-1 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $c->category->singular() }}</p>
                        @unless ($isFree)<p class="absolute right-3.5 top-3.5 rounded-full bg-ink px-2.5 py-1 text-caption font-medium text-white">Booked</p>@endunless
                    </div>
                    <div class="flex flex-1 flex-col gap-3 p-4 lg:p-5">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <h2 class="flex items-center gap-2 text-[20px] font-semibold leading-7 text-ink">@if ($c->makeLogoUrl())<img src="{{ $c->makeLogoUrl() }}" alt="" width="30" height="14" class="h-4 w-auto shrink-0">@endif{{ $c->name }}</h2>
                                @if ($c->or_similar)<p class="text-caption font-medium text-ink-secondary">or similar</p>@endif
                            </div>
                            <div class="text-right">
                                <p class="flex items-baseline justify-end gap-1"><span class="text-[26px] font-semibold leading-8 tracking-[-0.02em] text-ink">{{ Money::format($c->daily_rate_cents, true) }}</span><span class="text-caption font-medium text-ink-secondary">/day</span></p>
                                <p class="text-caption font-medium text-ink-secondary">{{ Money::format($row['rental']) }} for {{ $days }} {{ str('day')->plural($days) }}</p>
                            </div>
                        </div>
                        <ul class="flex flex-wrap gap-2 text-caption font-medium text-ink-secondary">
                            @if ($c->seats)<li class="flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1"><x-site-seats class="size-3.5" aria-hidden="true" />{{ $c->seats }} seats</li>@endif
                            @if ($c->doors)<li class="flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1"><x-site-car class="size-3.5" aria-hidden="true" />{{ $c->doors }} doors</li>@endif
                            @if ($c->fuel_type)<li class="flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1"><x-site-fuel class="size-3.5" aria-hidden="true" />{{ $c->fuel_type }}</li>@endif
                        </ul>
                        <div class="mt-auto pt-1">
                            @if (! $isFree)
                                <p class="rounded-2xl bg-subtle px-4 py-3 text-center text-label-s font-medium text-ink-secondary">{{ $c->displayName() }} is booked for these dates. Try other dates.</p>
                            @elseif ($isChosen)
                                <button type="button" wire:click="select('{{ $c->slug }}')" class="drc-press flex h-12 w-full items-center justify-center gap-2 rounded-full bg-gulf text-button-m font-semibold text-ink" aria-label="{{ $c->displayName() }} selected, continue"><x-site-check class="drc-check-pop size-5" aria-hidden="true" />Selected</button>
                            @else
                                <x-site::button type="button" wire:click="select('{{ $c->slug }}')" data-track="select_item" data-track-item-id="{{ $c->slug }}" data-track-price="{{ $c->daily_rate_cents ? $c->daily_rate_cents / 100 : '' }}" wire:loading.attr="disabled" class="w-full" aria-label="Select this car: {{ $c->displayName() }}">Select this car</x-site::button>
                            @endif
                        </div>
                    </div>
                </article>
            </li>
        @endforeach
    </ul>

    @if ($tripErrors === [] && $shown->isEmpty())
        @if ($filtering)
            <p class="rounded-3xl bg-surface p-6 text-center text-body-m text-ink-secondary shadow-sm">No cars match these filters. <button type="button" wire:click="clearFilters" class="font-medium text-ink underline">Clear filters</button></p>
        @else
        <p class="rounded-3xl bg-surface p-6 text-center text-body-m text-ink-secondary shadow-sm">No cars of this type online for these dates. @if ($business->phone())Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline">{{ $business->phone() }}</a>.@endif</p>
        @endif
    @endif
</div>
