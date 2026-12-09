{{-- Mobile extra row (Figma 321:598): icon, name, price, stock, round add or stepper. Selected rows tint brand-soft. --}}
@php $a = $row['addon']; $qty = $row['qty']; $left = $row['free']; $soldOut = $left !== null && $left <= 0 && $qty === 0; $atMax = $row['max'] !== null && $qty >= $row['max']; @endphp
<li wire:key="m-addon-{{ $a->id }}" class="flex items-center gap-3 border-b border-border p-3 transition-colors duration-200 last:border-0 {{ $qty > 0 ? 'is-selected bg-brand-soft' : '' }}">
    <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl {{ $qty > 0 ? 'bg-surface' : 'bg-brand-soft' }} text-gulf-deep">@include('livewire.booking.parts.addon-icon', ['icon' => $a->icon, 'class' => 'size-6'])</span>
    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
        <h3 class="text-label-m font-medium text-ink">{{ $a->name }}</h3>
        <p class="text-caption font-medium text-ink-secondary">@if ($a->price_cents !== null && $per){{ \App\Support\Money::format($a->price_cents) }} {{ $per }}@else Price on request @endif</p>
        @if ($left !== null)<p class="text-caption font-medium {{ $left - $qty <= 2 ? 'text-warning' : 'text-ink-secondary' }}">{{ $soldOut ? 'None left for your dates' : max(0, $left - $qty).' left for your dates' }}</p>@endif
    </div>
    @if ($qty > 0)
        <div class="flex items-center gap-1 rounded-full border border-border bg-surface p-1" role="group" aria-label="{{ $a->name }} quantity">
            <button type="button" wire:click="removeExtra({{ $a->id }})" class="drc-press flex size-9 items-center justify-center rounded-full bg-brand-soft text-gulf-deep" aria-label="One less {{ $a->name }}"><x-site-minus class="size-4" aria-hidden="true" /></button>
            <span class="w-6 text-center text-label-m font-medium tabular-nums" aria-live="polite">{{ $qty }}</span>
            <button type="button" wire:click="addExtra({{ $a->id }})" @disabled($atMax) class="drc-press flex size-9 items-center justify-center rounded-full bg-brand-soft text-gulf-deep disabled:opacity-40" aria-label="One more {{ $a->name }}"><x-site-plus class="size-4" aria-hidden="true" /></button>
        </div>
    @else
        <button type="button" wire:click="addExtra({{ $a->id }})" @disabled($soldOut) class="drc-press flex size-10 shrink-0 items-center justify-center rounded-full bg-ink text-white disabled:opacity-40" aria-label="Add {{ $a->name }}"><x-site-plus class="size-5" aria-hidden="true" /></button>
    @endif
</li>
