{{--
  Footer newsletter (Figma "Site footer · Compact" 561:1486, the Newsletter column): one email box with a round
  send button inside it, like the old destinrentacar.com footer. Works without JavaScript: a plain POST, back to
  #newsletter with "sent" or the error. Double opt-in by email.
--}}
@php
    $sent = session('newsletter') === 'sent';
    $error = $errors->getBag('newsletter')->first('email');
@endphp
<section id="newsletter" data-newsletter aria-labelledby="newsletter-title" class="flex scroll-mt-6 flex-col gap-2.5 lg:w-[320px] lg:shrink-0">
    <h2 id="newsletter-title" class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-white/60">Newsletter</h2>
    <p class="text-body-s text-[#cfdbdc]">Subscribe for our latest updates and news.</p>
    <div aria-live="polite">
        @if ($sent)
            <p class="flex items-center gap-2.5 rounded-2xl bg-white/[0.08] px-4 py-3 text-body-s text-white"><x-site-check class="size-5 shrink-0 text-gulf" aria-hidden="true" />Almost done. Check your inbox and tap the link to confirm.</p>
        @else
            <form method="POST" action="{{ route('newsletter.subscribe') }}" class="flex flex-col gap-1.5" novalidate>
                @csrf
                <label for="newsletter-email" class="sr-only">Email address</label>
                <div @class(['flex h-12 items-center gap-1.5 rounded-full bg-white/[0.06] p-1 pl-4 focus-within:ring-2 focus-within:ring-gulf',
                    'border border-white/[0.14]' => ! $error, 'border-[1.5px] border-[#ff9e99]' => $error])>
                    <input id="newsletter-email" name="email" type="email" inputmode="email" autocomplete="email" required maxlength="254"
                        value="{{ old('email') }}" placeholder="Type your email"
                        @if ($error) aria-invalid="true" aria-describedby="newsletter-error" @endif
                        class="h-full w-full min-w-0 flex-1 bg-transparent text-body-s text-white placeholder:text-white/50 focus:outline-none">
                    {{-- Honeypot: hidden from people and screen readers; bots fill it in. --}}
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <button type="submit" aria-label="Subscribe" class="drc-press flex size-10 shrink-0 items-center justify-center rounded-full bg-gulf text-ink transition-colors duration-quick ease-standard hover:bg-gulf-500">
                        <x-site-arrow-right class="size-[18px]" aria-hidden="true" />
                    </button>
                </div>
                @if ($error)<p id="newsletter-error" class="text-caption font-medium text-[#ff9e99]">{{ $error }}</p>@endif
            </form>
        @endif
    </div>
</section>
