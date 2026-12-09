{{-- Booking flow (Figma page 3:8 desktop, 159:177 mobile). One step at a time, the trip summary beside it. --}}
@php
    use App\Livewire\Booking\BookingFlow;
    use App\Support\Money;
    $quote = $class ? $this->quote : null;
    $total = $quote && $quote->isComplete() ? $quote->totalCents : null;
@endphp
<div class="min-h-dvh bg-bg">
    @include('livewire.booking.parts.header')

    <main id="main" class="mx-auto grid w-full max-w-[1440px] gap-6 px-4 pb-36 pt-5 lg:grid-cols-[minmax(0,1fr)_420px] lg:gap-8 lg:px-[60px] lg:pb-24 lg:pt-8">
        <div wire:key="step-{{ $step }}" class="drc-step-in min-w-0" data-dir="{{ $direction }}">
            @if ($this->holdExpired())
                @include('livewire.booking.parts.hold-expired')
            @else
                @include('livewire.booking.steps.'.$step)
            @endif
        </div>
        <aside class="hidden lg:block" aria-label="Your trip">
            <div class="sticky top-24">
                @include('livewire.booking.parts.summary', ['compact' => false])
            </div>
        </aside>
    </main>

    @if ($step !== 'vehicle')
        @include('livewire.booking.parts.checkout-bar')
        <x-site::sheet name="price" label="Price details" eyebrow="Your trip" title="Price details">
            @include('livewire.booking.parts.summary', ['compact' => true])
        </x-site::sheet>
    @endif
</div>
