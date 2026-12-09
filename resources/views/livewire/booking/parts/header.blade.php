{{-- Booking header. Desktop (Figma 311:1421): logo, 8-step stepper, hold timer, phone. Mobile (320:1061): back, title, timer, progress. --}}
@php
    use App\Livewire\Booking\BookingFlow;
    $labels = ['Trip'] + array_combine(range(1, count(BookingFlow::STEPS)), array_values(BookingFlow::STEPS));
    $current = $stepNumber;
@endphp
<header class="sticky top-0 z-30 border-b border-border bg-surface/95 backdrop-blur-sm">
    {{-- Desktop --}}
    <div class="mx-auto hidden h-[68px] max-w-[1440px] items-center gap-6 px-[60px] lg:flex">
        <a href="{{ route('home') }}" aria-label="Destin Rent A Car home"><x-site::logo size="sm" /></a>
        <ol class="flex flex-1 items-center justify-center gap-2" aria-label="Booking steps">
            @for ($n = 1; $n <= BookingFlow::TOTAL_STEPS; $n++)
                @php $name = $labels[$n - 1] ?? null; @endphp
                @if ($n > 1)<li aria-hidden="true" class="h-px w-5 {{ $n <= $current ? 'bg-gulf' : 'bg-border' }}"></li>@endif
                <li class="flex items-center gap-1.5 text-label-s font-medium {{ $n === $current ? 'text-ink' : 'text-ink-secondary' }}" @if ($n === $current) aria-current="step" @endif>
                    @if ($n < $current)
                        <span class="drc-check-pop flex size-6 items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-3.5" aria-hidden="true" /></span>
                    @elseif ($n === $current)
                        <span class="flex size-6 items-center justify-center rounded-full bg-ink text-caption text-white">{{ $n }}</span>
                    @else
                        <span class="flex size-6 items-center justify-center rounded-full bg-subtle text-caption">{{ $n }}</span>
                    @endif
                    @if ($name && $n <= $current)<span>{{ $name }}</span>@else<span class="sr-only">Step {{ $n }}{{ $name ? ': '.$name : '' }}</span>@endif
                </li>
            @endfor
        </ol>
        @include('livewire.booking.parts.timer')
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex h-9 items-center gap-2 rounded-full bg-subtle px-3.5 text-label-s font-medium text-ink"><x-site-phone class="size-4" aria-hidden="true" />{{ $business->phone() }}</a>
        @endif
    </div>

    {{-- Mobile --}}
    <div class="flex flex-col gap-2.5 px-4 pb-2.5 pt-[max(10px,env(safe-area-inset-top))] lg:hidden">
        <div class="flex items-center gap-2">
            @if ($step === 'vehicle')
                <a href="{{ route('home') }}" class="drc-press flex size-10 items-center justify-center rounded-full bg-subtle text-ink" aria-label="Back to home"><x-site-chevron-left class="size-5" aria-hidden="true" /></a>
            @else
                <button type="button" wire:click="back" class="drc-press flex size-10 items-center justify-center rounded-full bg-subtle text-ink" aria-label="Back"><x-site-chevron-left class="size-5" aria-hidden="true" /></button>
            @endif
            <div class="flex flex-1 flex-col items-center">
                <p class="text-label-m font-medium text-ink">{{ BookingFlow::STEPS[$step] }}</p>
                <p class="text-caption font-medium text-ink-secondary">Step {{ $current }} of {{ BookingFlow::TOTAL_STEPS }}</p>
            </div>
            <div class="flex min-w-10 justify-end">@include('livewire.booking.parts.timer', ['short' => true])</div>
        </div>
        <div class="grid grid-cols-8 gap-1" aria-hidden="true">
            @for ($n = 1; $n <= BookingFlow::TOTAL_STEPS; $n++)
                <span class="h-1 rounded-full transition-colors duration-300 {{ $n <= $current ? 'bg-gulf' : 'bg-border' }}"></span>
            @endfor
        </div>
    </div>
</header>
