{{--
  Error page shell (Figma "Website — Error pages", 1440 + 390). One car scene per status with a single
  tap/keyboard action; the result is read out in the hint (aria-live). Built to render even when the
  database is down (500, 503): business details, nav and footer are optional.
  Vars: $code, $title, $heading, $body, $action (scene aria-label), $hint, $primary [label, href], $secondary [label, href].
--}}
@php
    $business = null;
    $phone = null;
    $tel = null;
    $nav = '';
    $footer = '';
    try {
        $business = app(\App\Domain\Settings\BusinessIdentity::class);
        $name = $business->name();
        $phone = $business->phone();
        $tel = $business->phoneE164();
        $nav = \Illuminate\Support\Facades\Blade::render('<x-site::nav :business="$business" />', ['business' => $business]);
        $footer = \Illuminate\Support\Facades\Blade::render('<x-site::footer :business="$business" :newsletter="false" class="hidden lg:block" />', ['business' => $business]);
    } catch (\Throwable) {
        $business = null;
        $name = 'Destin Rent A Car';
    }
    $retry = (int) ($retryAfter ?? 0);
    $links = [['Find a car', route('book')], ['Delivery & pickup', route('delivery')], ['FAQ', route('faq')], ['Manage my booking', route('booking.manage')]];
    $call = $phone ? ['Call or text us', 'tel:'.$tel] : ['Back home', route('home')];
    $secondary = ($secondary[0] ?? null) === 'call' ? $call : $secondary;
@endphp
<x-site-layout :title="$title.' · '.$name" description="{{ $body }}">
    <x-slot:head><meta name="robots" content="noindex"></x-slot:head>
    <div class="mx-auto hidden max-w-[1280px] px-10 pt-6 lg:block">{!! $nav !!}</div>
    <header class="flex items-center gap-2 px-5 pb-2 pt-[max(12px,env(safe-area-inset-top))] lg:hidden">
        <x-site::logo size="sm" />
        <span class="flex-1"></span>
        @if ($phone)
            <a href="tel:{{ $tel }}" class="drc-press flex size-11 items-center justify-center rounded-full bg-ink text-white" aria-label="Call or text {{ $phone }}"><x-site-phone class="size-5" aria-hidden="true" /></a>
        @endif
    </header>

    <main id="main" class="mx-auto w-full max-w-[1440px] px-5 pb-12 pt-2 lg:px-20 lg:pb-24 lg:pt-16">
        <div x-data="errorScene({{ (int) $code }}, {{ $retry }})" data-retry-after="{{ $retry }}"
             class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-14 lg:rounded-[32px] lg:border lg:border-border lg:bg-surface lg:p-12 lg:shadow-sm">
            <div class="flex min-w-0 flex-1 flex-col gap-4 lg:gap-5">
                <p class="w-fit rounded-full bg-brand-soft px-3 py-1.5 text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Error {{ $code }}</p>
                <h1 class="text-[32px] font-semibold leading-[38px] tracking-[-0.02em] text-ink lg:text-[40px] lg:leading-[44px]">{{ $heading }}</h1>
                <p class="text-body-m text-ink-secondary lg:text-body-l">{{ $body }}</p>
                <div class="flex flex-col gap-3 pt-1 sm:flex-row lg:pt-2">
                    <x-site::button :href="$primary[1]" :icon="null" x-bind:class="ready ? '' : 'pointer-events-none opacity-50'" x-bind:aria-disabled="ready ? 'false' : 'true'">{{ $primary[0] }}</x-site::button>
                    <x-site::button :href="$secondary[1]" variant="white" :icon="null" class="border-[1.5px] border-border-strong">{{ $secondary[0] }}</x-site::button>
                </div>
                <p class="flex w-fit items-center gap-2 rounded-full border border-dashed border-border-strong px-3.5 py-2 text-label-s font-medium text-ink-secondary" aria-live="polite">
                    <x-site-car class="size-4 shrink-0" aria-hidden="true" />
                    <span x-text="message">{{ $hint }}</span>
                </p>
                <hr class="my-1 border-border">
                <nav aria-labelledby="next-h" class="flex flex-col gap-3">
                    <h2 id="next-h" class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Where to next</h2>
                    <ul class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:gap-x-5 lg:gap-y-2">
                        @foreach ($links as [$label, $href])
                            <li><a href="{{ $href }}" class="group inline-flex items-center gap-1 text-label-m font-medium text-gulf-deep hover:underline">{{ $label }}<x-site-arrow-right class="size-4 transition-transform duration-quick group-hover:translate-x-0.5" aria-hidden="true" /></a></li>
                        @endforeach
                    </ul>
                </nav>
                @if ($phone)
                    <p class="flex items-center gap-2 text-body-s text-ink-secondary"><x-site-phone class="size-4" aria-hidden="true" />Need a hand? <a href="tel:{{ $tel }}" class="font-medium text-ink underline-offset-2 hover:underline">Call or text {{ $phone }}</a></p>
                @endif
            </div>
            <button type="button" data-error-scene="{{ $code }}" aria-label="{{ $action }}" x-on:click="act()" x-bind:class="state"
                    class="drc-err-scene order-first flex h-[240px] w-full shrink-0 cursor-pointer items-end overflow-hidden rounded-3xl bg-brand-soft focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-gulf-deep lg:order-none lg:h-[440px] lg:w-[620px]">
                @include('errors.scenes.'.$code)
            </button>
        </div>
    </main>
    {!! $footer !!}
</x-site-layout>
