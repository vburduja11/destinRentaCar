{{--
  Footer newsletter signup (Figma "Newsletter signup" 541:1389: Desktop / Mobile × Default / Error / Success).
  Works without JavaScript: a plain POST, back to #newsletter with "sent" or the error. Double opt-in by email.
--}}
@php
    $sent = session('newsletter') === 'sent';
    $error = $errors->getBag('newsletter')->first('email');
@endphp
<section id="newsletter" data-newsletter aria-labelledby="newsletter-title"
    class="flex scroll-mt-6 flex-col gap-5 rounded-3xl border border-white/12 bg-white/[0.06] px-5 py-6 lg:flex-row lg:items-center lg:gap-16 lg:px-10 lg:py-8">
    <div class="flex min-w-0 flex-1 flex-col gap-2">
        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf">Newsletter</p>
        <h2 id="newsletter-title" class="text-h4 font-semibold text-white lg:text-h3">News from the Emerald Coast</h2>
        <p class="text-body-s text-on-deep-soft">A few emails a year: new cars, the best times to book and local tips. Unsubscribe anytime.</p>
    </div>
    <div class="flex w-full flex-col gap-2 lg:w-[520px] lg:shrink-0" aria-live="polite">
        @if ($sent)
            <p class="flex items-center gap-3 rounded-2xl bg-white/[0.08] px-[18px] py-3.5 text-body-s text-white"><x-site-check class="size-6 shrink-0 text-gulf" aria-hidden="true" />Almost done. Check your inbox and tap the link to confirm.</p>
        @else
            <form method="POST" action="{{ route('newsletter.subscribe') }}" class="flex flex-col gap-2" novalidate>
                @csrf
                <label for="newsletter-email" class="text-label-s font-medium text-on-deep-soft">Email address</label>
                <div class="flex flex-col gap-2.5 lg:flex-row">
                    <input id="newsletter-email" name="email" type="email" inputmode="email" autocomplete="email" required maxlength="254"
                        value="{{ old('email') }}" placeholder="you@example.com"
                        @if ($error) aria-invalid="true" aria-describedby="newsletter-error" @endif
                        @class(['h-[52px] w-full min-w-0 shrink-0 rounded-full lg:w-auto lg:flex-1 bg-white/[0.08] px-5 text-body-m text-white placeholder:text-on-deep-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-gulf',
                            'border border-white/[0.18]' => ! $error, 'border-[1.5px] border-[#ff9e99]' => $error])>
                    {{-- Honeypot: hidden from people and screen readers; bots fill it in. --}}
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <button type="submit" class="drc-press h-[52px] shrink-0 rounded-full bg-gulf px-6 text-button-m font-semibold text-ink transition-colors duration-quick ease-standard hover:bg-gulf-500">Subscribe</button>
                </div>
                @if ($error)<p id="newsletter-error" class="text-caption font-medium text-[#ff9e99]">{{ $error }}</p>@endif
                <p class="text-caption font-medium text-on-deep-soft">We only use your email for this newsletter. See our <a href="{{ route('legal', 'privacy') }}" class="text-white underline underline-offset-2">Privacy policy</a>.</p>
            </form>
        @endif
    </div>
</section>
