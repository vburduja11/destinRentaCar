{{--
  FAQ (Figma "FAQ · Desktop 1440" 491:415, "FAQ · Mobile 390" 493:802). Every answer comes from FaqCatalog,
  built from the business rules. Search filters as you type; the topic rail follows the group in view.
--}}
@use('Illuminate\Support\Str')
@php
    $icons = ['Booking & payment' => 'card', 'Drivers & documents' => 'user', 'Pickup & return' => 'map-pin', 'On the road' => 'car-outline'];
    $total = collect($groups)->flatten()->count();
    $settled = collect($groups)->flatten()->reject->pending->values();
@endphp
<x-site::page title="FAQ" description="Answers about booking, payment, drivers, delivery and returns at Destin Rent A Car in Miramar Beach, FL." wide>
    <div x-data="faqPage">
        {{-- 01 Hero with search --}}
        <section class="mx-auto max-w-[1440px] px-5 pt-2 lg:px-20 lg:pt-10" aria-labelledby="faq-title">
            <div class="relative flex flex-col gap-4 overflow-hidden rounded-[28px] bg-gulf-800 p-6 lg:items-center lg:gap-5 lg:rounded-[32px] lg:px-20 lg:py-[72px] lg:text-center">
                <div class="drc-glow pointer-events-none absolute -right-40 -top-56 size-[560px] rounded-full bg-[radial-gradient(closest-side,#00d1a84d,#00d1a800)]" aria-hidden="true"></div>
                <p class="drc-step-in relative text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf">Help center</p>
                <h1 id="faq-title" class="drc-step-in relative max-w-[760px] text-[44px] font-semibold leading-[46px] tracking-[-0.04em] text-white text-balance [animation-delay:80ms] lg:text-[64px] lg:leading-[64px]">Questions? We have <span class="text-gulf">answers.</span></h1>
                <p class="drc-step-in relative hidden max-w-[560px] text-body-l text-on-deep-soft [animation-delay:160ms] lg:block">Everything about booking, drivers, pickup and the road. Still stuck? We pick up the phone.</p>
                <div class="drc-step-in relative w-full [animation-delay:240ms] lg:max-w-[640px]" role="search">
                    <label for="faq-search" class="sr-only">Search questions</label>
                    <div class="flex items-center gap-3 rounded-full bg-surface py-2 pl-5 pr-2 shadow-md ring-gulf transition-shadow duration-quick focus-within:ring-4">
                        <x-site-search class="size-5 shrink-0 text-ink-secondary" aria-hidden="true" />
                        <input id="faq-search" type="search" x-model="query" autocomplete="off" placeholder="Search questions, like “deposit” or “airport”" class="h-9 min-w-0 flex-1 bg-transparent text-body-m text-ink placeholder:text-ink-muted focus:outline-none">
                        <span class="flex h-9 min-w-9 items-center justify-center rounded-full bg-gulf px-2 text-label-s font-medium text-ink" aria-live="polite"><span x-text="shown">{{ $total }}</span><span class="sr-only"> questions shown</span></span>
                    </div>
                </div>
            </div>
        </section>

        {{-- Mobile topic chips --}}
        <nav class="-mb-2 overflow-x-auto px-5 pb-2 pt-5 lg:hidden" aria-label="Topics">
            <ul class="flex w-max gap-2">
                @foreach ($groups as $name => $faqs)
                    <li><a href="#{{ Str::slug($name) }}" class="drc-topic flex h-10 items-center rounded-full border px-4 text-label-s font-medium" :class="topic === '{{ Str::slug($name) }}' ? 'border-ink bg-ink text-white' : 'border-border bg-surface text-ink'">{{ Str::before($name, ' &') }}</a></li>
                @endforeach
            </ul>
        </nav>

        {{-- 02 Questions --}}
        <section class="mx-auto flex max-w-[1440px] flex-col gap-6 px-5 pb-16 pt-6 lg:flex-row lg:gap-12 lg:px-20 lg:pb-28 lg:pt-14" aria-label="Questions">
            <aside class="hidden w-[280px] shrink-0 lg:block">
                <div class="sticky top-8 flex flex-col gap-2">
                    <p class="pb-1 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Topics</p>
                    <nav aria-label="Topics">
                        <ul class="flex flex-col gap-1">
                            @foreach ($groups as $name => $faqs)
                                <li>
                                    <a href="#{{ Str::slug($name) }}" class="drc-topic flex items-center gap-3 rounded-2xl px-3.5 py-3" :class="topic === '{{ Str::slug($name) }}' ? 'bg-surface shadow-sm' : 'hover:bg-subtle'" :aria-current="topic === '{{ Str::slug($name) }}' ? 'location' : false">
                                        <span class="drc-topic flex size-8 items-center justify-center rounded-full" :class="topic === '{{ Str::slug($name) }}' ? 'bg-gulf text-ink' : 'bg-brand-soft text-gulf-deep'"><x-dynamic-component :component="'site-'.($icons[$name] ?? 'info')" class="size-4" aria-hidden="true" /></span>
                                        <span class="flex-1 text-label-m font-medium" :class="topic === '{{ Str::slug($name) }}' ? 'text-ink' : 'text-ink-secondary'">{{ $name }}</span>
                                        <span class="text-label-s text-ink-muted">{{ count($faqs) }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                    <div class="mt-4 flex flex-col items-start gap-3 rounded-[24px] bg-brand-soft p-6">
                        <span class="flex size-11 items-center justify-center rounded-full bg-gulf"><x-site-phone class="size-5 text-ink" aria-hidden="true" /></span>
                        <p class="text-h4 font-semibold text-ink">Still have a question?</p>
                        @if ($business->phone())
                            <p class="text-body-s text-ink-secondary">Call or text {{ $business->phone() }}.</p>
                            <x-site::button :href="'tel:'.$business->phoneE164()" icon="">Call or Text</x-site::button>
                        @else
                            <a href="mailto:{{ $business->email() }}" class="text-body-s font-medium text-ink underline-offset-4 hover:underline">{{ $business->email() }}</a>
                        @endif
                    </div>
                </div>
            </aside>

            <div class="flex min-w-0 flex-1 flex-col gap-8 lg:gap-10">
                @foreach ($groups as $name => $faqs)
                    <div id="{{ Str::slug($name) }}" data-group="{{ Str::slug($name) }}" class="flex scroll-mt-8 flex-col gap-3 lg:gap-4" x-show="groupVisible($el)" x-reveal>
                        <h2 class="flex items-baseline gap-2.5 text-[24px] font-semibold leading-8 tracking-[-0.02em] text-ink lg:text-[32px] lg:leading-[38px]">{{ $name }} <span class="text-label-s font-medium text-ink-muted">{{ count($faqs) }}</span></h2>
                        <x-site::faq-list :faqs="$faqs" :prefix="Str::slug($name)" :open="$loop->first ? Str::slug($name).'-'.Str::slug($faqs[0]->question) : null" filter />
                    </div>
                @endforeach

                <div x-show="shown === 0" x-cloak x-transition.opacity class="flex flex-col items-center gap-3 rounded-[24px] bg-surface px-6 py-12 text-center shadow-sm">
                    <span class="drc-stuck flex size-14 items-center justify-center rounded-full bg-brand-soft"><x-site-search class="size-6 text-gulf-deep" aria-hidden="true" /></span>
                    <p class="text-h4 font-semibold text-ink">No question matches “<span x-text="query"></span>”.</p>
                    <p class="text-body-s text-ink-secondary">@if ($business->phone())Call or text <a href="tel:{{ $business->phoneE164() }}" class="font-medium text-ink underline-offset-4 hover:underline">{{ $business->phone() }}</a> and we will answer it.@else Contact us and we will answer it.@endif</p>
                    <button type="button" @click="query = ''" class="drc-press rounded-full border-[1.5px] border-border-strong px-5 py-2.5 text-label-m font-medium text-ink hover:bg-subtle">Clear search</button>
                </div>

                <div class="flex flex-col gap-3 rounded-[24px] bg-brand-soft p-5 lg:hidden">
                    <p class="text-h4 font-semibold text-ink">Still have a question?</p>
                    @if ($business->phone())
                        <p class="text-body-s text-ink-secondary">Call or text {{ $business->phone() }}.</p>
                        <x-site::button :href="'tel:'.$business->phoneE164()" icon="" class="w-full">Call or Text</x-site::button>
                    @endif
                </div>
            </div>
        </section>
    </div>

    @include('site.info.cta')

    @if ($settled->isNotEmpty())
        <script type="application/ld+json">{!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $settled->map(fn ($f) => ['@type' => 'Question', 'name' => $f->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer]])->all(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endif
</x-site::page>
