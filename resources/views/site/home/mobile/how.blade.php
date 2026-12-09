{{-- How it works, mobile (Figma 290:640): steps card. --}}
<section id="m-how" class="flex flex-col gap-3 pt-7" aria-labelledby="m-how-title">
    @include('site.home.mobile.section-header', ['title' => 'Booked in three easy steps', 'id' => 'm-how-title'])
    <div class="px-4">
        <ol class="flex flex-col rounded-3xl bg-surface px-4 py-1.5 shadow-sm" x-reveal>
            @foreach ([['Choose your ride', 'Pick dates, places and a vehicle class that fits your group.'], ['Reserve your dates', 'Add extras, upload your license and pay securely online.'], ['Hit the road', 'Meet us at the office or the airport, sign, and you are off.']] as $i => [$title, $text])
                <li class="flex items-start gap-3.5 border-b border-border py-3.5 last:border-b-0">
                    <span class="drc-step-disc flex size-8 shrink-0 items-center justify-center rounded-full text-label-m font-medium {{ $i === 0 ? 'bg-gulf text-ink' : 'bg-brand-soft text-gulf-deep' }}" style="--d: {{ 0.2 + $i * 0.12 }}s" aria-hidden="true">{{ $i + 1 }}</span>
                    <span class="flex min-w-0 flex-1 flex-col gap-0.5"><span class="text-label-m font-medium text-ink"><span class="sr-only">Step {{ $i + 1 }}: </span>{{ $title }}</span><span class="text-body-s text-ink-secondary">{{ $text }}</span></span>
                </li>
            @endforeach
        </ol>
    </div>
</section>
