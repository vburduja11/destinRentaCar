{{-- Mobile checkout bar (Figma 320:1062): total, "Price details" opens the sheet, Next. --}}
<div class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 rounded-t-3xl bg-surface px-4 pb-[max(14px,env(safe-area-inset-bottom))] pt-3.5 shadow-lift lg:hidden">
    <div class="flex min-w-0 flex-1 flex-col">
        @if ($total !== null)
            <p class="flex items-baseline gap-1.5">@include('livewire.booking.parts.odometer', ['cents' => $total, 'size' => 'text-[24px] leading-8'])<span class="text-caption font-medium text-ink-secondary">total</span></p>
        @else
            <p class="text-label-m font-medium text-ink-secondary">Total to be confirmed</p>
        @endif
        <button type="button" @click="$dispatch('open-sheet', 'price')" class="flex w-fit items-center gap-1 text-label-s font-medium text-gulf-deep" aria-haspopup="dialog">Price details<x-site-chevron-right class="size-4 -rotate-90" aria-hidden="true" /></button>
    </div>
    @if ($step === 'payment')
        <x-site::button type="button" x-data @click="$dispatch('stripe-submit')">Pay now</x-site::button>
    @else
        <x-site::button type="button" wire:click="{{ $step === 'review' ? 'pay' : 'next' }}" wire:loading.attr="disabled">{{ $step === 'review' ? 'Pay' : 'Next' }}</x-site::button>
    @endif
</div>
