{{-- More, mobile (Figma 290:856) + legal footer (290:909). --}}
@php
    $moreLinks = [
        ['user', 'About us', route('home').'#m-why-title'],
        ['receipt', 'Manage my booking', route('booking.manage')],
        ['delivery', 'Delivery & pickup', route('delivery')],
        ['info', 'How it works', route('how-it-works')],
        ['message', 'FAQ', route('faq')],
        ['plus', 'Extras', route('book')],
        ['file', 'Rental terms', route('legal', 'terms')],
        ['lock', 'Privacy', route('legal', 'privacy')],
        ['close', 'Cancellation', route('legal', 'cancellation')],
    ];
@endphp
<section class="flex flex-col gap-3 pt-7" aria-labelledby="m-more-title">
    @include('site.home.mobile.section-header', ['title' => 'More', 'id' => 'm-more-title'])
    <ul class="mx-4 flex flex-col overflow-hidden rounded-3xl bg-surface shadow-sm">
        @foreach ($moreLinks as [$icon, $text, $href])
            <li class="border-b border-border last:border-b-0">
                <a href="{{ $href }}" class="flex items-center gap-3 px-4 py-3.5 text-label-m font-medium text-ink active:bg-subtle"><x-dynamic-component :component="'site-'.$icon" class="size-5 text-ink-secondary" aria-hidden="true" /><span class="flex-1">{{ $text }}</span><x-site-chevron-right class="size-[18px] text-ink-secondary" aria-hidden="true" /></a>
            </li>
        @endforeach
    </ul>
</section>
<footer class="flex flex-col items-center gap-1 px-5 pb-32 pt-6 text-center text-label-s text-ink-secondary">
    <p>© {{ now()->year }} {{ $business->name() }}</p>
    <p>Payments secured by Stripe @if ($business->instagramUrl()) · <a href="{{ $business->instagramUrl() }}" target="_blank" rel="noopener" class="underline-offset-4 hover:underline">Instagram</a>@endif @if ($business->facebookUrl()) · <a href="{{ $business->facebookUrl() }}" target="_blank" rel="noopener" class="underline-offset-4 hover:underline">Facebook</a>@endif</p>
</footer>
