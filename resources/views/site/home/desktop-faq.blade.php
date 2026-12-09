{{-- 08 FAQ, desktop (Figma 277:482). Answer opens with grid rows 0fr → 1fr, icon turns, 300 ms in-out. --}}
<section id="faq" class="mx-auto max-w-[1440px] px-20 pb-24 pt-28" aria-labelledby="faq-title">
    <div class="flex items-start gap-20">
        <div class="sticky top-8 flex w-[424px] shrink-0 flex-col gap-5">
            <x-site::section-title id="faq-title" eyebrow="FAQ" lead="Good to " accent="know." />
            <p class="text-body-m text-ink-secondary" x-reveal>
                @if (config('drc.approval_labels'))Answers marked “Policy pending” are waiting for the owner. @endif Still unsure? Call or text us.
            </p>
            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="flex w-fit items-center gap-2 rounded-md text-label-m font-medium text-ink hover:text-gulf-deep" x-reveal>
                    <x-site-phone class="size-[18px] text-gulf-deep" aria-hidden="true" />Call or Text {{ $business->phone() }}
                </a>
            @endif
        </div>
        <div class="flex min-w-0 flex-1 flex-col gap-3" x-data="{ open: 2 }">
            @foreach ($faqs as $i => $faq)
                <div class="rounded-[20px] border border-border transition-[background-color,box-shadow] duration-smooth ease-in-out" :class="open === {{ $i }} ? 'bg-surface shadow-sm' : 'bg-bg'" x-reveal style="--i: {{ min($i, 4) }}">
                    <h3>
                        <button type="button" id="faq-q-{{ $i }}" aria-controls="faq-a-{{ $i }}" :aria-expanded="open === {{ $i }}" @click="open = open === {{ $i }} ? null : {{ $i }}" class="group flex w-full items-center gap-4 rounded-[20px] px-6 py-5 text-left">
                            <span class="flex-1 text-h4 font-semibold text-ink">{{ $faq->question }}</span>
                            <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full transition-colors duration-smooth ease-in-out" :class="open === {{ $i }} ? 'bg-ink text-white' : 'bg-brand-soft text-gulf-deep group-hover:bg-gulf/30'" aria-hidden="true">
                                <x-site-minus class="absolute size-[18px]" />
                                <x-site-minus class="absolute size-[18px] transition-[rotate,opacity] duration-smooth ease-in-out" ::class="open === {{ $i }} ? 'rotate-180 opacity-0' : 'rotate-90'" />
                            </span>
                        </button>
                    </h3>
                    <div id="faq-a-{{ $i }}" role="region" aria-labelledby="faq-q-{{ $i }}" class="drc-accordion" :class="open === {{ $i }} && 'is-open'">
                        <div>
                            <div class="flex flex-col items-start gap-3 px-6 pb-5">
                                <p class="text-body-m text-ink-secondary">{{ $faq->answer }}</p>
                                @if ($faq->pending)<x-policy-label variant="policy_pending" />@endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
