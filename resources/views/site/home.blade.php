{{--
  Homepage. Figma "Website — Homepage": desktop 1440 (274:1357) from lg up, mobile 390 (287:526) below.
  The two layouts differ in order and shape, so each has its own tree built from the same data.
--}}
<x-site-layout>
    <x-slot:head>@include('site.partials.business-jsonld')</x-slot:head>
    <main id="main">
        <div class="hidden lg:block">
            @include('site.home.desktop-hero')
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
    <x-site::footer :business="$business" class="hidden lg:block" />
    <x-site::contact-launcher :business="$business" class="max-lg:hidden" />
    @include('site.home.mobile.nav')
    @include('site.home.mobile.sheets')
</x-site-layout>
