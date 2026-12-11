{{-- The page's own H1 markup, or the agency's plain-text override (Agency › Page SEO). --}}
@php $override = app(\App\Domain\Site\Seo\CurrentPage::class)->h1(); @endphp
@if ($override){{ $override }}@else{{ $slot }}@endif
