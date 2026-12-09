{{-- Contact card, mobile (Figma 290:812). --}}
<section class="px-4 pt-7" aria-labelledby="m-contact-title">
    <div class="flex flex-col gap-3.5 rounded-3xl bg-gulf-800 p-5" x-reveal>
        <h2 id="m-contact-title" class="text-h3 font-semibold text-white">Your Emerald Coast ride is waiting.</h2>
        <ul class="flex flex-col gap-2 text-body-s text-on-deep-soft">
            @if ($business->phone())<li class="flex items-center gap-2.5"><x-site-phone class="size-4 text-gulf" aria-hidden="true" /><a href="tel:{{ $business->phoneE164() }}">{{ $business->phone() }}</a></li>@endif
            @if ($business->email())<li class="flex items-center gap-2.5"><x-site-message class="size-4 text-gulf" aria-hidden="true" /><a href="mailto:{{ $business->email() }}">{{ $business->email() }}</a></li>@endif
            <li class="flex items-center gap-2.5"><x-site-map-pin class="size-4 text-gulf" aria-hidden="true" /><a href="{{ $business->directionsUrl() }}" target="_blank" rel="noopener">{{ $business->addressOneLine() }}</a></li>
            @if ($business->phone())<li class="flex items-center gap-2.5"><x-site-clock class="size-4 text-gulf" aria-hidden="true" />Call anytime</li>@endif
        </ul>
        <div class="flex gap-2.5">
            <button type="button" @click="$dispatch('open-sheet', 'contact')" aria-haspopup="dialog" class="drc-press flex h-12 flex-1 items-center justify-center rounded-full bg-gulf text-button-m font-semibold text-ink">Call or Text</button>
            <a href="{{ route('book') }}" class="drc-press flex h-12 flex-1 items-center justify-center rounded-full border-[1.5px] border-border-strong bg-white text-button-m font-semibold text-gulf-800">Find a car</a>
        </div>
    </div>
</section>
