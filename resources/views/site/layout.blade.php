@php
    // Indexable pages take their title, description and share card from PublicPages; everything else is noindex.
    // rescue(): error pages (500, 503) must still render when the database is down.
    $seo = app(\App\Domain\Site\Seo\CurrentPage::class)->page();
    $pageTitle = $seo?->title ?? ($title ?? 'Destin Rent A Car · Car rental in Miramar Beach and Destin, FL');
    // Optional IDs from Agency › Search settings; empty = nothing added.
    $searchIds = rescue(fn () => ['ga4' => app(\App\Domain\Site\Seo\SiteFacts::class)->text('seo.ga4_id'), 'google' => app(\App\Domain\Site\Seo\SiteFacts::class)->text('seo.google_verification'), 'bing' => app(\App\Domain\Site\Seo\SiteFacts::class)->text('seo.bing_verification')], [], report: false);
    $pageDescription = $seo?->description ?? ($description ?? 'Beach-ready cars in Miramar Beach and Destin, Florida. Free pickup at our office or contactless airport delivery.');
@endphp
<!DOCTYPE html>
<html lang="en-US" @if (! empty($searchIds['ga4'])) data-ga4="{{ $searchIds['ga4'] }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    @if (! empty($searchIds['google']))<meta name="google-site-verification" content="{{ $searchIds['google'] }}">@endif
    @if (! empty($searchIds['bing']))<meta name="msvalidate.01" content="{{ $searchIds['bing'] }}">@endif
    @include('site.partials.seo-head', ['seo' => $seo, 'pageTitle' => $pageTitle, 'pageDescription' => $pageDescription, 'canonical' => $canonical ?? null])
    <meta name="theme-color" content="#f6fbfa">
    <link rel="preload" href="{{ Vite::asset('resources/fonts/geist/Geist-Variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{ $head ?? '' }}
</head>
<body x-data class="min-h-dvh bg-bg font-sans text-body-m text-ink antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-label-m focus:text-white">Skip to content</a>
    {{ $slot }}
    @if (! empty($searchIds['ga4']))@include('site.partials.cookie-consent')@endif
    @if ($seo && ! $seo->noindex)<script type="module" src="{{ Vite::asset('resources/js/vitals.js') }}" defer></script>@endif
    @livewireScriptConfig
</body>
</html>
