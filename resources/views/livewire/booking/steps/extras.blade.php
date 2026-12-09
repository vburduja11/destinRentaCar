{{-- Step 3 · Extras (Figma 314:1494, mobile 321:598). Stock and caps come from AvailabilityService and the extra itself. --}}
@php
    use App\Support\Money;
    $model = app(\App\Domain\Settings\Policy::class)->get('booking.addon_pricing');
    $per = ['per_trip' => 'per trip', 'per_day' => 'per day', 'per_day_capped' => 'per day'][$model] ?? null;
    $groups = $this->extras->groupBy(fn ($r) => $r['addon']->icon === 'child-seat' ? 'Family' : 'Beach gear');
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1.5">
        <p class="hidden text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep lg:block">Step {{ $stepNumber }} of 8 · Extras</p>
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">Enhance your trip</h1>
        <p class="text-body-s text-ink-secondary">Add what you need. Everything is optional.</p>
    </div>
    @error('addons')<p class="drc-error rounded-2xl bg-error-bg px-4 py-3 text-body-s text-error" role="alert">{{ $message }}</p>@enderror
    @error('hold')<p class="drc-error rounded-2xl bg-warning-bg px-4 py-3 text-body-s text-ink" role="alert">{{ $message }}</p>@enderror
    @forelse ($groups as $group => $rows)
        <section class="flex flex-col gap-3" aria-labelledby="group-{{ Str::slug($group) }}">
            <h2 id="group-{{ Str::slug($group) }}" class="text-h4 font-semibold text-ink">{{ $group }}</h2>
            <ul class="flex flex-col overflow-hidden rounded-[24px] bg-surface shadow-sm lg:hidden">
                @foreach ($rows as $row)
                    @include('livewire.booking.parts.extra-row')
                @endforeach
            </ul>
            <ul class="hidden gap-3 lg:grid lg:grid-cols-2">
                @foreach ($rows as $row)
                    @php $a = $row['addon']; $qty = $row['qty']; $left = $row['free']; $soldOut = $left !== null && $left - $qty <= 0 && $qty === 0; $atMax = $row['max'] !== null && $qty >= $row['max']; @endphp
                    <li wire:key="addon-{{ $a->id }}">
                        <article class="drc-selectable flex h-full flex-col gap-4 rounded-[24px] border-[1.5px] bg-surface p-4 shadow-sm lg:p-5 {{ $qty > 0 ? 'is-selected border-gulf' : 'border-transparent' }}">
                            <div class="flex items-start gap-4">
                                <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-gulf-deep">@include('livewire.booking.parts.addon-icon', ['icon' => $a->icon])</span>
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <h3 class="text-label-m font-medium text-ink">{{ $a->name }}</h3>
                                    @if ($a->description)<p class="text-caption font-medium text-ink-secondary">{{ $a->description }}</p>@endif
                                    <p class="text-label-s font-medium text-ink">
                                        @if ($a->price_cents !== null && $per){{ Money::format($a->price_cents) }} {{ $per }}@else<span class="text-ink-secondary">Price on request</span>@endif
                                    </p>
                                </div>
                            </div>
                            <div class="mt-auto flex items-center gap-3 border-t border-border pt-3.5">
                                <p class="flex-1 text-caption font-medium {{ $left !== null && $left <= 2 ? 'text-warning' : 'text-ink-secondary' }}">
                                    @if ($left !== null){{ $soldOut ? 'None left for your dates' : max(0, $left - $qty).' left for your dates' }}<br>@endif
                                    @if ($a->max_per_reservation)<span class="text-ink-secondary">Max {{ $a->max_per_reservation }} per booking</span>@endif
                                </p>
                                @if ($qty > 0)
                                    <div class="flex items-center gap-1 rounded-full border border-border p-1" role="group" aria-label="{{ $a->name }} quantity">
                                        <button type="button" wire:click="removeExtra({{ $a->id }})" class="drc-press flex size-10 items-center justify-center rounded-full bg-brand-soft text-gulf-deep" aria-label="One less {{ $a->name }}"><x-site-minus class="size-5" aria-hidden="true" /></button>
                                        <span class="w-8 text-center text-label-m font-medium tabular-nums text-ink" aria-live="polite">{{ $qty }}</span>
                                        <button type="button" wire:click="addExtra({{ $a->id }})" @disabled($atMax) class="drc-press flex size-10 items-center justify-center rounded-full bg-brand-soft text-gulf-deep disabled:opacity-40" aria-label="One more {{ $a->name }}"><x-site-plus class="size-5" aria-hidden="true" /></button>
                                    </div>
                                @else
                                    <button type="button" wire:click="addExtra({{ $a->id }})" @disabled($soldOut) aria-pressed="false" class="drc-press h-11 rounded-full border-[1.5px] border-border-strong px-5 text-button-m font-semibold text-ink hover:bg-subtle disabled:opacity-40" aria-label="Add {{ $a->name }}">Add</button>
                                @endif
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p class="rounded-3xl bg-surface p-6 text-body-m text-ink-secondary shadow-sm">No extras online right now.</p>
    @endforelse
    <div class="flex justify-between gap-3 lg:hidden">
        <button type="button" wire:click="back" class="text-button-m font-semibold text-gulf-deep">Back</button>
    </div>
</div>
