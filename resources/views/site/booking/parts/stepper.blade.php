{{-- Booking header with the 8 steps (Figma 311:858). $current: 7 (agreement) or 8 (done); $signed: step 7 done. --}}
@php $labels = ['Trip', 'Vehicle', 'Extras', 'Drivers', 'Review', 'Payment', 'Agreement', 'Done']; @endphp
<header class="border-b border-border bg-surface">
    <div class="mx-auto flex h-17 max-w-[1440px] items-center gap-6 px-4 lg:px-[60px]">
        <a href="{{ route('home') }}" aria-label="{{ $business->name() }} home"><x-site::logo size="sm" /></a>
        <ol class="hidden flex-1 items-center justify-center gap-2 lg:flex" aria-label="Booking steps">
            @foreach ($labels as $i => $name)
                @php
                    $n = $i + 1;
                    $done = $n < $current && ($n !== 7 || $signed);
                    $later = ! $done && $n !== $current;
                @endphp
                @if ($n > 1)<li aria-hidden="true" class="h-px w-5 {{ $n <= $current && ! ($n === 8 && ! $signed) ? 'bg-gulf' : 'bg-border' }}"></li>@endif
                <li class="flex items-center gap-1.5 text-label-s font-medium {{ $n === $current ? 'text-ink' : 'text-ink-secondary' }}" @if ($n === $current) aria-current="step" @endif>
                    @if ($n === $current)
                        <span class="flex size-6 items-center justify-center rounded-full bg-ink text-caption text-white">{{ $n }}</span>
                    @elseif ($done)
                        <span class="flex size-6 items-center justify-center rounded-full bg-gulf text-ink"><x-site-check class="size-3.5" aria-hidden="true" /></span>
                    @else
                        <span class="flex size-6 items-center justify-center rounded-full bg-subtle text-caption">{{ $n }}</span>
                    @endif
                    <span>{{ $name }}</span>
                    @if ($n === 7 && $later && $current === 8)<span class="sr-only">: {{ $signsOnline ?? false ? 'not signed yet' : 'signed at pickup' }}</span>@endif
                </li>
            @endforeach
        </ol>
        @if ($business->phone())
            <a href="tel:{{ $business->phoneE164() }}" class="drc-press ml-auto flex h-9 items-center gap-2 rounded-full bg-subtle px-3.5 text-label-s font-medium text-ink"><x-site-phone class="size-4" aria-hidden="true" /><span class="max-sm:sr-only">{{ $business->phone() }}</span></a>
        @endif
    </div>
</header>
