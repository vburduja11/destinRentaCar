{{--
  Homepage. Figma "Website — Homepage": desktop 1440 (274:1357) from lg up, mobile 390 (287:526) below.
  The two layouts differ in order and shape, so each has its own tree built from the same data.
--}}
<x-site-layout>
    {{-- The hero is the largest paint: fetch it first, AVIF where the browser takes it. --}}
    <x-slot:head><link rel="preload" as="image" type="image/avif" imagesrcset="{{ asset('images/site/hero-mustang-768.avif') }} 768w, {{ asset('images/site/hero-mustang.avif') }} 1536w" imagesizes="100vw" fetchpriority="high"></x-slot:head>
    <main id="main">
        <div class="hidden lg:block">
            @include('site.home.desktop-hero')
            <div class="mx-auto max-w-[1440px] px-20 pt-16"><x-site::quick-answer page="home" id="quick-answer-desktop" class="!mt-0" /></div>
            @include('site.home.desktop-fleet')
            @include('site.home.desktop-explore')
            @include('site.home.desktop-places')
            @include('site.home.desktop-how')
            @include('site.home.desktop-why')
            @include('site.home.desktop-reviews')
            @include('site.home.desktop-faq')
            @include('site.home.desktop-cta')
        </div>
        <div class="lg:hidden" x-init="$store.faq = @js(collect($faqs)->map(fn ($f) => ['q' => $f->question, 'a' => $f->answer])->all())">
            @include('site.home.mobile.hero')
            <div class="px-5 pt-6"><x-site::quick-answer page="home" id="quick-answer-mobile" class="!mt-0" /></div>
            @include('site.home.mobile.search')
            @include('site.home.mobile.types')
            @include('site.home.mobile.popular')
            @include('site.home.mobile.places')
            @include('site.home.mobile.how')
            @include('site.home.mobile.why')
            @include('site.home.mobile.explore')
            @include('site.home.mobile.faq')
            @include('site.home.mobile.contact')
            @include('site.home.mobile.more')
        </div>
    </main>
    <x-site::footer :business="$business" :phone-legal="false" />
    <x-site::contact-launcher :business="$business" class="max-lg:hidden" />
    @include('site.home.mobile.nav')
    @include('site.home.mobile.sheets')
</x-site-layout>
