{{-- Figma 336:404 "03 Change dates & extend". --}}
@php
    use App\Support\LocalTime;
    use App\Support\Money;
    $q = $this->quote;
    $old = $r->quote ?? [];
    $rows = $q ? [
        ['Was · '.$r->days.' '.str('day')->plural($r->days), $r->total_cents],
        ['Now · '.$q->quote->days.' '.str('day')->plural($q->quote->days), $q->newTotal()],
    ] : [];
    $input = 'h-[52px] w-full rounded-2xl border-[1.5px] bg-surface pl-12 pr-3 text-body-m text-ink focus:border-gulf';
@endphp
<div class="mx-auto flex max-w-[1120px] flex-col gap-6">
    <div class="flex flex-col gap-2">
        @include('livewire.manage.parts.back', ['number' => $r->number])
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">{{ $extend ? 'Extend your rental' : 'Change your dates' }}</h1>
        <p class="text-body-m text-ink-secondary">We re-check that the car is free and update the price. You pay or get back the difference.</p>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
        <section class="flex flex-col gap-5 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6" aria-label="New dates">
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['pickupAt' => 'Pickup', 'returnAt' => 'Return'] as $model => $text)
                    @php $locked = $model === 'pickupAt' && ($started || $extend); @endphp
                    <div class="flex flex-col gap-1.5">
                        <label for="m-{{ $model }}" class="text-label-s font-medium text-ink">{{ $text }}</label>
                        <div class="relative">
                            <x-site-calendar class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-gulf-deep" aria-hidden="true" />
                            <input id="m-{{ $model }}" type="datetime-local" step="1800" wire:model.live.debounce.400ms="{{ $model }}" @disabled($locked)
                                class="{{ $input }} {{ $locked ? 'border-border bg-subtle text-ink-secondary' : 'border-border-strong' }}">
                        </div>
                        @if ($locked)<p class="text-caption text-ink-secondary">{{ $started ? 'Your trip has started.' : 'Same pickup.' }} @if ($extend && ! $started)<a href="{{ route('manage.dates', $r->number) }}" class="font-medium text-gulf-deep underline underline-offset-2">Change pickup too</a>@endif</p>@endif
                    </div>
                @endforeach
            </div>

            @if ($q && $q->ok())
                <div class="drc-step-in flex gap-3 rounded-2xl bg-success-bg px-4 py-3.5" role="status">
                    <x-site-check class="mt-0.5 size-5 shrink-0 text-success" aria-hidden="true" />
                    <p class="text-body-s text-ink"><span class="block font-medium text-success">The car is free for your new dates</span>{{ $r->vehicleClass->displayName() }} is available until {{ LocalTime::format($q->trip->returnAt, 'D, M j') }}.</p>
                </div>
            @elseif ($q)
                <div class="drc-step-in flex gap-3 rounded-2xl bg-error-bg px-4 py-3.5" role="alert">
                    <x-site-info class="mt-0.5 size-5 shrink-0 text-error" aria-hidden="true" />
                    <p class="text-body-s text-ink"><span class="block font-medium text-error">We cannot make this change</span>{{ $q->problems[0] }}</p>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-label-s font-medium text-ink-secondary">Quick extend:</span>
                @foreach ([1 => '+1 day', 2 => '+2 days', 7 => '+1 week'] as $days => $label)
                    @php $on = $q && LocalTime::fromUtc($q->trip->returnAt)->equalTo(LocalTime::fromUtc($r->return_at)->addDays($days)); @endphp
                    <button type="button" wire:click="quickExtend({{ $days }})" aria-pressed="{{ $on ? 'true' : 'false' }}" @class(['drc-press h-9 rounded-full px-4 text-label-s font-semibold', 'bg-ink text-white' => $on, 'border border-border-strong text-ink hover:bg-subtle' => ! $on])>{{ $label }}</button>
                @endforeach
            </div>

            @unless ($instant)
                <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5">
                    <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
                    <p class="text-body-s text-ink"><span class="block font-medium text-info">Our team confirms date changes</span>Send a request and we confirm by email. Nothing is charged until then.</p>
                </div>
            @endunless
        </section>

        @include('livewire.manage.parts.price-change', ['quote' => $q && $q->ok() ? $q : null, 'rows' => $rows, 'empty' => 'Pick new dates to see the new price.', 'instant' => $instant, 'card' => $card])
    </div>
</div>
