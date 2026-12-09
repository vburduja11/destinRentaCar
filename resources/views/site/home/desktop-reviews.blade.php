{{--
  07 Testimonials, desktop (Figma 277:434). We never show invented ratings or quotes: until the owner
  shares approved reviews the placeholders only appear with the approval labels on (drc.approval_labels).
--}}
@if (config('drc.approval_labels'))
    <section class="bg-surface" aria-labelledby="reviews-title">
        <div class="mx-auto flex max-w-[1440px] flex-col gap-10 px-20 py-24">
            <x-site::section-title id="reviews-title" eyebrow="Reviews" lead="What " accent="renters say." />
            <ul class="grid grid-cols-3 gap-5">
                @foreach (['Placeholder review. A real renter quote goes here once the owner shares approved reviews.', 'Placeholder review. We never show invented ratings or quotes.', 'Placeholder review. Short, specific and about the trip.'] as $i => $quote)
                    <li class="flex flex-col items-start gap-5 rounded-3xl bg-bg p-7" x-reveal style="--i: {{ $i }}">
                        <span class="text-[64px] font-semibold leading-[64px] text-gulf" aria-hidden="true">“</span>
                        <p class="text-body-l text-ink">{{ $quote }}</p>
                        <p class="flex items-center gap-3 text-label-s font-medium text-ink-secondary"><span class="size-10 rounded-full bg-brand-soft"></span>Renter name, city</p>
                        <x-policy-label variant="not_configured" />
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
