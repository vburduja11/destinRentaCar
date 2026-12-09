{{--
  05 How it works, desktop (Figma 276:501). Signature "Car on How it works": at 20% visible a small car
  drives the line left → right in 1.8 s (in-out), the road draws behind it, and each disc pops 0.9 → 1
  as the car reaches it (0.49 / 0.9 / 1.31 s). Reduced motion: car parked at step 3, all steps shown.
--}}
<section id="how-it-works" class="mx-auto max-w-[1440px] px-20 pb-24 pt-28" aria-labelledby="how-title">
    <x-site::section-title id="how-title" eyebrow="How it works" lead="Booked in " accent="three easy steps." />
    <div class="relative mt-10" x-reveal>
        <div class="drc-road absolute left-[17.3%] right-[12.9%] top-[27px] h-0.5 bg-gradient-to-r from-gulf to-ink" aria-hidden="true"></div>
        <div class="pointer-events-none absolute left-[14%] right-[14%] top-[-6px] z-10 h-6" aria-hidden="true">
            <div class="drc-road-car relative size-full">
                <x-site::car-drawing class="absolute -right-6 bottom-0 h-[22px] w-14" />
            </div>
        </div>
        <ol class="relative grid grid-cols-3 gap-[100px]">
            @foreach ([
                ['Choose your ride', 'Pick dates, places and a vehicle class that fits your group.', '0.49s'],
                ['Reserve your dates', 'Add extras, upload your license and pay securely online.', '0.9s'],
                ['Hit the road', 'Meet us at the office or the airport, sign, and you are off.', '1.31s'],
            ] as $i => [$title, $text, $delay])
                <li class="flex flex-col items-center gap-3.5 text-center">
                    <span class="drc-step-disc flex size-14 items-center justify-center rounded-full border-[6px] border-bg text-h4 font-semibold {{ $i === 2 ? 'bg-ink text-white' : 'bg-gulf text-ink' }}" style="--d: {{ $delay }}" aria-hidden="true">{{ $i + 1 }}</span>
                    <h3 class="text-h3 font-semibold text-ink"><span class="sr-only">Step {{ $i + 1 }}: </span>{{ $title }}</h3>
                    <p class="w-80 text-body-m text-ink-secondary">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
