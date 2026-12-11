{{-- Canonical, share card (Open Graph + Twitter), search verification and JSON-LD. Private pages: noindex only. --}}
@php
    $url = $seo?->canonical ?? ($canonical ?? url()->current());
@endphp
<link rel="canonical" href="{{ $url }}">
@if ($seo?->noindex)<meta name="robots" content="noindex, follow">@endif
@if ($seo)
    @php $site = app(\App\Domain\Settings\BusinessIdentity::class)->name(); @endphp
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $site }}">
    <meta property="og:locale" content="en_US">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:image" content="{{ $seo->image() }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $seo->image() }}">
    @php $schema = app(\App\Domain\Site\Seo\Schema::class); @endphp
    @foreach ($schema->forPage($seo) as $json)
        <script type="application/ld+json">{!! $json !!}</script>
    @endforeach
@else
    <meta name="robots" content="noindex, nofollow">
@endif
