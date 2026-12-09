{{--
  How it works (Figma "How it works · Desktop 1440" 489:307, "How it works · Mobile 390" 493:681).
  Signature motion: the road sticks under the header and its car drives to the step you are reading;
  the step chips light up as you go. Reduced motion: the road jumps, nothing slides.
--}}
@php
    $steps = [
        [
            'key' => 'Book', 'title' => 'Book online', 'icon' => 'calendar',
            'text' => 'Pick your dates, where to meet and a car. Add extras and drivers, then pay in full by card. Your car is held for you while you check out.',
            'points' => [['calendar', 'Dates and places'], ['car-outline', 'Choose a car'], ['plus', 'Extras and drivers'], ['card', 'Pay in full by card']],
        ],
        [
            'key' => 'Get ready', 'title' => 'Paperwork done before you arrive', 'icon' => 'license',
            'text' => 'Upload a photo of your driver’s license'.($insuranceCard ? ' and your insurance card' : '').'. Our team checks it by hand, then you sign the rental agreement online. Your '.$prefix.' booking number arrives by email.',
            'points' => [['upload', $insuranceCard ? 'License and insurance card' : 'Driver’s license photo'], ['license', 'Checked by our team'], ['sign', 'Sign the agreement online']],
        ],
        [
            'key' => 'Pick up', 'title' => 'Pick up your car',
            'icon' => $airports ? 'airport' : 'home',
            'text' => $airports
                ? 'At our office we hand you the keys. At the airport it is self-service: once you are approved, signed and paid, we park the car and email you that you are good to go, with the lot, row and spot and where to find the keys. No photos needed.'
                : 'When everything is approved you are good to go. Come to our office and we hand you the keys.',
            'points' => array_values(array_filter([
                ['home', 'Office: we meet you'],
                $airports ? ['airport', 'Airport: car and keys waiting'] : null,
                ['shield', "Refundable deposit hold {$depositWhen}"],
            ])),
        ],
        [
            'key' => 'Return', 'title' => 'Return and go', 'icon' => 'map-pin',
            'text' => ($airports ? 'Bring the car back to the place you chose. At the airport, follow the drop-off instructions we email you, leave the keys and tap “Car dropped off” in Manage My Booking. ' : 'Bring the car back to our office. ')
                .'Our team inspects the car, notes the fuel level (E, 1/4, 1/2, 3/4 or F) and the mileage, then releases your deposit hold.',
            'points' => [['map-pin', 'Same or another place'], ['fuel', 'Fuel checked E to F'], ['receipt', 'Receipt by email']],
        ],
    ];
    $bring = [
        ['license', 'Valid driver’s license', 'The same one you uploaded. It must not expire before your return date.'],
        ...($insuranceCard ? [['shield', 'Your insurance card', 'The card you uploaded when you booked.']] : []),
        ['card', 'The card you paid with', 'Bring the same card you used to book.'],
        ['user', 'Every driver', 'Each driver shows a license and meets the minimum age.'],
    ];
    $rules = [
        ['card', 'Pay in full when you book', 'Every fee is shown line by line before you pay.'],
        ['shield', 'Deposit hold '.$depositWhen, 'A refundable hold on your card, released after the return.'],
        ['calendar', 'Changes are paid when saved', 'If a change costs more, you pay the difference in full right away.'],
        ['phone', 'Booked by phone?', 'Your booking stays “Awaiting payment” until it is paid.'],
    ];
@endphp
<x-site::page title="How it works" description="Book online, pay once, and meet us at our Miramar Beach office or your airport. Four steps from booking to beach." wide>
    <div x-data="tripProgress({{ count($steps) }})">
        {{-- 01 Hero --}}
        <section class="mx-auto flex max-w-[1440px] flex-col gap-4 px-5 pb-6 pt-4 lg:items-center lg:gap-5 lg:px-20 lg:pb-14 lg:pt-20 lg:text-center" aria-labelledby="how-title">
            <p class="drc-step-in text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">How it works</p>
            <h1 id="how-title" class="drc-step-in max-w-[880px] text-[44px] font-semibold leading-[46px] tracking-[-0.04em] text-ink text-balance [animation-delay:80ms] lg:text-[64px] lg:leading-[64px]">From booking to beach in <span class="text-gulf-deep">four</span> steps.</h1>
            <p class="drc-step-in max-w-[640px] text-body-m text-ink-secondary [animation-delay:160ms] lg:text-body-l">Book online, do the paperwork before you arrive, and pick up at our office{{ $airports ? ' or straight from airport parking' : '' }}.</p>
        </section>

        {{-- 02 Road: sticky, the car follows the step in view --}}
        <div class="sticky top-0 z-20 bg-bg/85 px-5 py-3 backdrop-blur supports-[backdrop-filter]:bg-bg/70 lg:px-20">
            <div class="mx-auto max-w-[1280px]">
                <nav aria-label="Steps" class="-mx-5 overflow-x-auto px-5 lg:mx-0 lg:px-0">
                    <ol class="flex w-max gap-2 lg:mx-auto">
                        @foreach ($steps as $i => $s)
                            <li>
                                <a href="#step-{{ $i + 1 }}" class="drc-press flex items-center gap-2 rounded-full border py-1.5 pl-1.5 pr-4 text-label-m font-medium transition-colors duration-quick ease-standard"
                                    :class="step >= {{ $i }} ? 'border-ink bg-ink text-white' : 'border-border bg-surface text-ink hover:bg-subtle'" :aria-current="step === {{ $i }} ? 'step' : false">
                                    <span class="flex size-6 items-center justify-center rounded-full text-label-s transition-colors duration-quick" :class="step >= {{ $i }} ? 'bg-gulf text-ink' : 'bg-brand-soft text-gulf-deep'">{{ $i + 1 }}</span>{{ $s['key'] }}
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
                <div class="relative mt-3 h-12" aria-hidden="true" :style="{ '--p': progress }">
                    <div class="absolute inset-x-0 top-[21px] h-1.5 rounded-full bg-border"></div>
                    <div class="drc-trip-fill absolute left-0 top-[21px] h-1.5 rounded-full bg-gulf"></div>
                    <div class="absolute inset-x-0 top-[23px] flex justify-around opacity-80">
                        @for ($l = 0; $l < 12; $l++)<span class="h-0.5 w-7 rounded-full bg-surface"></span>@endfor
                    </div>
                    <span class="drc-trip-car absolute top-0 flex size-12 items-center justify-center rounded-full bg-gulf shadow-md"><x-site-car class="size-6 text-ink" /></span>
                </div>
            </div>
        </div>

        {{-- 03 Steps --}}
        <section class="mx-auto flex max-w-[1440px] flex-col gap-4 px-5 pt-6 lg:gap-6 lg:px-20 lg:pt-14" aria-label="The four steps">
            @foreach ($steps as $i => $s)
                @php $dark = $i % 2 === 1; @endphp
                <article id="step-{{ $i + 1 }}" data-step="{{ $i }}" class="scroll-mt-40 flex flex-col gap-6 rounded-[28px] bg-surface p-5 shadow-sm lg:flex-row lg:items-center lg:gap-14 lg:rounded-[32px] lg:p-10" x-reveal aria-labelledby="step-{{ $i + 1 }}-title">
                    <div @class(['flex min-w-0 flex-1 flex-col gap-4', 'lg:order-2' => $dark])>
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 items-center justify-center rounded-full bg-gulf text-label-m font-medium text-ink">{{ $i + 1 }}</span>
                            <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Step {{ $i + 1 }} · {{ $s['key'] }}</p>
                        </div>
                        <h2 id="step-{{ $i + 1 }}-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[32px] lg:leading-[38px]">{{ $s['title'] }}</h2>
                        <p class="max-w-[520px] text-body-m text-ink-secondary">{{ $s['text'] }}</p>
                        <ul class="flex flex-col gap-2.5">
                            @foreach ($s['points'] as $p => [$icon, $point])
                                <li class="drc-point flex items-center gap-2.5 text-label-m font-medium text-ink" style="--i: {{ $p }}">
                                    <span class="flex size-7 items-center justify-center rounded-full bg-brand-soft"><x-dynamic-component :component="'site-'.$icon" class="size-3.5 text-gulf-deep" aria-hidden="true" /></span>{{ $point }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div @class(['relative flex h-56 shrink-0 flex-col items-center justify-center gap-4 overflow-hidden rounded-[24px] lg:h-[300px] lg:w-[520px]', 'bg-gulf-800' => $dark, 'bg-brand-soft' => ! $dark, 'lg:order-1' => $dark]) aria-hidden="true">
                        <span @class(['drc-orbit absolute size-[260px] rounded-full border border-dashed', 'border-gulf/30' => $dark, 'border-gulf-deep/20' => ! $dark])></span>
                        <span @class(['relative flex size-24 items-center justify-center rounded-full shadow-md transition-transform duration-smooth ease-pop lg:size-[120px]', 'bg-gulf' => $dark, 'bg-surface' => ! $dark]) :class="step === {{ $i }} && 'scale-110'">
                            <span class="drc-map-halo absolute inset-0 rounded-full bg-gulf/30" x-show="step === {{ $i }}"></span>
                            <x-dynamic-component :component="'site-'.$s['icon']" @class(['relative size-12 lg:size-14', 'text-ink' => $dark, 'text-gulf-deep' => ! $dark]) />
                        </span>
                        <span @class(['relative text-h3 font-semibold', 'text-white' => $dark, 'text-ink' => ! $dark])>{{ $s['key'] }}</span>
                    </div>
                </article>
            @endforeach
        </section>
    </div>

    {{-- 04 What to bring --}}
    <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pt-14 lg:gap-8 lg:px-20 lg:pt-28" aria-labelledby="bring-title">
        <div class="flex flex-col gap-3" x-reveal>
            <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Checklist</p>
            <h2 id="bring-title" class="text-[30px] font-semibold leading-[36px] tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[46px]">What to bring to pickup</h2>
        </div>
        <ul class="grid gap-3 lg:grid-cols-4 lg:gap-6" x-data="{ done: [] }">
            @foreach ($bring as $i => [$icon, $title, $text])
                <li x-reveal style="--i: {{ $i }}">
                    <label class="flex h-full cursor-pointer items-center gap-3.5 rounded-[20px] bg-surface p-4 shadow-sm transition-shadow duration-quick hover:shadow-md lg:flex-col lg:items-start lg:gap-3.5 lg:rounded-[24px] lg:p-6">
                        <span class="flex w-full items-center gap-3 lg:justify-between">
                            <span class="hidden size-11 items-center justify-center rounded-full bg-brand-soft lg:flex"><x-dynamic-component :component="'site-'.$icon" class="size-5 text-gulf-deep" aria-hidden="true" /></span>
                            <input type="checkbox" class="peer sr-only" value="{{ $i }}" x-model="done">
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full border-[1.5px] border-border-strong text-transparent transition-colors duration-quick peer-checked:border-gulf peer-checked:bg-gulf peer-checked:text-ink peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 lg:order-2"><x-site-check class="drc-check-pop size-4" aria-hidden="true" /></span>
                            <span class="text-label-m font-medium text-ink lg:hidden">{{ $title }}</span>
                        </span>
                        <span class="hidden text-h4 font-semibold text-ink lg:block">{{ $title }}</span>
                        <span class="hidden text-body-s text-ink-secondary lg:block">{{ $text }}</span>
                    </label>
                </li>
            @endforeach
            <li class="col-span-full text-body-s text-ink-secondary" aria-live="polite"><span x-text="done.length"></span> of {{ count($bring) }} ready. Tick them off as you pack.</li>
        </ul>
    </section>

    {{-- 05 Payments --}}
    <section class="mx-auto max-w-[1440px] px-5 pb-14 pt-14 lg:px-20 lg:pb-28 lg:pt-28" aria-labelledby="pay-title">
        <div class="flex flex-col gap-6 rounded-[28px] bg-gulf-800 p-6 lg:flex-row lg:gap-16 lg:rounded-[32px] lg:p-14" x-reveal>
            <div class="flex flex-col gap-4 lg:w-[420px] lg:shrink-0">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf">Payments</p>
                <h2 id="pay-title" class="text-[30px] font-semibold leading-[36px] tracking-[-0.03em] text-white lg:text-[40px] lg:leading-[46px]">One payment. No surprises at the counter.</h2>
                <p class="text-body-m text-on-deep-soft">Payments run through Stripe. Your card details never touch our servers.</p>
            </div>
            <ul class="grid flex-1 gap-3 sm:grid-cols-2 lg:gap-4">
                @foreach ($rules as $i => [$icon, $title, $text])
                    <li class="flex flex-col gap-2.5 rounded-[24px] bg-ink p-5 lg:p-6" x-reveal style="--i: {{ $i }}">
                        <span class="flex size-10 items-center justify-center rounded-full bg-gulf"><x-dynamic-component :component="'site-'.$icon" class="size-[18px] text-ink" aria-hidden="true" /></span>
                        <h3 class="text-h4 font-semibold text-white">{{ $title }}</h3>
                        <p class="text-body-s text-on-deep-soft">{{ $text }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('site.info.cta')
</x-site::page>
