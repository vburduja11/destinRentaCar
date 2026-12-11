{{-- Search bar on step 2 (Figma 311:1422 / 312:1254 invalid dates): place, pickup, return. Changes reprice right away. --}}
@php $tripErrors = $this->tripErrors; @endphp
<div x-data="{ elsewhere: @js($returnPlace !== $pickupPlace) }" class="flex flex-col gap-2.5">
    <div class="grid gap-2 rounded-[24px] bg-surface p-2 shadow-sm lg:grid-cols-[1.1fr_1fr_1fr] lg:gap-0 lg:rounded-full">
        <label class="relative flex items-center gap-3 rounded-2xl px-3 py-2 lg:rounded-full">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-site-map-pin class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-caption font-medium text-ink-secondary" x-text="elsewhere ? 'Pickup' : 'Pickup & return'">Pickup &amp; return</span>
                <select wire:model.live="pickupPlace" x-on:change="if (! elsewhere) $wire.set('returnPlace', $event.target.value)" class="-ml-1 w-full cursor-pointer truncate rounded-md bg-transparent text-label-m font-medium text-ink" aria-label="Pickup place">
                    @foreach ($places as $p)<option value="{{ $p['code'] }}">{{ $p['title'] }}{{ $p['free'] ? ' · Free' : '' }}</option>@endforeach
                </select>
            </span>
        </label>
        @foreach (['pickupAt' => ['Pickup', 'pickup_at'], 'returnAt' => ['Return', 'return_at']] as $model => [$text, $key])
            <label class="relative flex items-center gap-3 rounded-2xl px-3 py-2 lg:rounded-full lg:border-l lg:border-border {{ isset($tripErrors[$key]) ? 'ring-[1.5px] ring-error' : '' }}">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-site-calendar class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-caption font-medium text-ink-secondary">{{ $text }}</span>
                    <input type="datetime-local" wire:model.live.debounce.400ms="{{ $model }}" step="1800" class="-ml-0.5 w-full cursor-pointer bg-transparent text-label-m font-medium text-ink" aria-label="{{ $text }} date and time" @if (isset($tripErrors[$key])) aria-invalid="true" aria-describedby="err-{{ $key }}" @endif>
                </span>
            </label>
        @endforeach
    </div>
    <div x-show="elsewhere" x-cloak class="flex items-center gap-3 rounded-full bg-surface px-3 py-2 shadow-sm">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft"><x-site-map-pin class="size-[18px] text-gulf-deep" aria-hidden="true" /></span>
        <label class="flex min-w-0 flex-1 flex-col"><span class="text-caption font-medium text-ink-secondary">Return</span>
            <select wire:model.live="returnPlace" class="-ml-1 w-full cursor-pointer rounded-md bg-transparent text-label-m font-medium text-ink">
                @foreach ($places as $p)<option value="{{ $p['code'] }}">{{ $p['title'] }}</option>@endforeach
            </select>
        </label>
    </div>
    @if ($pickupPlace === 'custom' || $returnPlace === 'custom')
        <div class="grid gap-2 sm:grid-cols-[auto_1fr]">
            <label class="flex items-center gap-3 rounded-full bg-surface px-4 py-2.5 shadow-sm {{ isset($tripErrors['zip']) ? 'ring-[1.5px] ring-error' : '' }}">
                <span class="text-label-s font-medium text-ink-secondary">ZIP code of your spot</span>
                <input type="text" inputmode="numeric" maxlength="10" wire:model.live.debounce.500ms="zip" autocomplete="postal-code" class="w-24 rounded-lg bg-subtle px-3 py-1.5 text-label-m font-medium text-ink" placeholder="32550" @if (isset($tripErrors['zip'])) aria-invalid="true" aria-describedby="err-zip" @endif>
            </label>
            <label class="flex min-w-0 items-center gap-3 rounded-full bg-surface px-4 py-2.5 shadow-sm {{ isset($tripErrors['spot']) ? 'ring-[1.5px] ring-error' : '' }}">
                <span class="shrink-0 text-label-s font-medium text-ink-secondary">Street address or hotel</span>
                <input type="text" maxlength="200" wire:model.live.debounce.500ms="spot" autocomplete="street-address" class="min-w-0 flex-1 rounded-lg bg-subtle px-3 py-1.5 text-label-m font-medium text-ink" placeholder="Hotel name or street" @if (isset($tripErrors['spot'])) aria-invalid="true" aria-describedby="err-spot" @endif>
            </label>
        </div>
    @endif
    <button type="button" @click="elsewhere = ! elsewhere; if (! elsewhere) $wire.set('returnPlace', $wire.pickupPlace)" :aria-pressed="elsewhere" class="flex w-fit items-center gap-1.5 rounded-md pl-1 text-label-s font-medium text-gulf-deep">
        <x-site-plus class="size-4 transition-transform duration-quick" ::class="elsewhere && 'rotate-45'" aria-hidden="true" /><span x-text="elsewhere ? 'Return to the same place' : 'Return somewhere else'">Return somewhere else</span>
    </button>
    @foreach ($tripErrors as $key => $messages)
        <p id="err-{{ $key }}" class="drc-error flex gap-2 text-label-s font-medium text-error" role="alert"><x-site-info class="mt-0.5 size-4 shrink-0" aria-hidden="true" /><span>{{ $messages[0] }}@if ($key === 'zip' && str_starts_with($messages[0], 'Call for a quote') && $business->phone()) <a href="tel:{{ $business->phoneE164() }}" class="underline underline-offset-4">Call {{ $business->phone() }}</a>@endif</span></p>
    @endforeach
</div>
