{{--
  Site footer (Figma "Site footer · Compact" 561:1486, page 3:2): small columns, not a second nav bar.
  Brand (logo, one line, social), Rent, Help, Contact, Newsletter; then a thin legal line.
  Social circles only for pages the business has set.
--}}
@props(['business', 'newsletter' => true, 'phoneLegal' => true]) {{-- phoneLegal: false where the page already prints the legal line on phones (home) --}}
@php
    $link = 'text-body-s text-[#cfdbdc] transition-colors duration-quick ease-standard hover:text-white';
    $heading = 'text-eyebrow font-semibold uppercase tracking-[0.12em] text-white/60';
    $columns = [
        'Rent' => ['Cars' => route('cars.index'), 'Locations' => route('locations.index'), 'Delivery' => route('delivery')],
        'Help' => ['How it works' => route('how-it-works'), 'FAQ' => route('faq'), 'Manage my booking' => route('booking.manage')],
    ];
    // SEO phase 2: Guides once one is published; a Google rating only when the agency sets a real one.
    $hasGuides = rescue(fn () => app(\App\Domain\Site\Seo\Posts::class)->published(\App\Models\Post::GUIDE)->isNotEmpty(), false, report: false);
    if ($hasGuides) {
        $columns['Help'] = ['Guides' => route('guides.index')] + $columns['Help'];
    }
    $rating = rescue(fn () => app(\App\Domain\Site\Seo\Schema::class)->rating(), null, report: false);
    $reviews = $rating ? rescue(fn () => app(\App\Domain\Site\Seo\SiteFacts::class)->text('seo.gbp_url'), null, report: false) : null;
@endphp
<footer {{ $attributes->class('bg-deepest') }}>
    <div class="mx-auto flex max-w-[1440px] flex-col gap-8 px-5 pb-8 pt-8 lg:gap-9 lg:px-20 lg:pb-7 lg:pt-12">
        <div class="flex flex-col gap-7 lg:flex-row lg:gap-12">
            <div class="flex flex-col gap-3.5 lg:w-[300px] lg:shrink-0">
                <div class="flex items-center justify-between">
                    <x-site::logo dark />
                </div>
                <p class="text-body-s text-on-deep-soft">Car rental in Miramar Beach, Destin and 30A.</p>
                @if ($rating)
                    <p data-rating class="text-body-s text-[#cfdbdc]"><span class="font-semibold text-white">{{ number_format($rating[0], 1) }}</span> <span aria-hidden="true" class="text-gulf">★</span> on Google · @if ($reviews)<a href="{{ $reviews }}" target="_blank" rel="noopener" class="underline underline-offset-2 hover:text-white">{{ number_format($rating[1]) }} reviews</a>@else{{ number_format($rating[1]) }} reviews @endif</p>
                @endif
                @if ($business->instagramUrl() || $business->facebookUrl())
                    <div class="flex gap-2" aria-label="Follow us">
                        @if ($business->instagramUrl())
                            <a href="{{ $business->instagramUrl() }}" target="_blank" rel="noopener" class="flex size-9 items-center justify-center rounded-full border border-white/20 text-white hover:bg-white/10" aria-label="Instagram (opens in a new tab)"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg></a>
                        @endif
                        @if ($business->facebookUrl())
                            <a href="{{ $business->facebookUrl() }}" target="_blank" rel="noopener" class="flex size-9 items-center justify-center rounded-full border border-white/20 text-body-m font-semibold text-white hover:bg-white/10" aria-label="Facebook (opens in a new tab)"><span aria-hidden="true">f</span></a>
                        @endif
                    </div>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-7 lg:flex lg:gap-12">
                @foreach ($columns as $title => $links)
                    <nav class="flex flex-col gap-2.5" aria-label="{{ $title }}">
                        <p class="{{ $heading }}">{{ $title }}</p>
                        <ul class="flex flex-col gap-2.5">
                            @foreach ($links as $text => $href)
                                <li><a href="{{ $href }}" class="{{ $link }}">{{ $text }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                @endforeach
                <div class="col-span-2 flex flex-col gap-2.5">
                    <p class="{{ $heading }}"><a href="{{ route('contact') }}" class="hover:text-white">Contact</a></p>
                    <ul class="flex flex-col gap-2.5">
                        @if ($business->phone())
                            <li><a href="tel:{{ $business->phoneE164() }}" class="{{ $link }}">{{ $business->phone() }}</a></li>
                        @endif
                        @if ($business->email())
                            <li><a href="mailto:{{ $business->email() }}" class="{{ $link }}">{{ $business->email() }}</a></li>
                        @endif
                        <li class="text-body-s text-[#cfdbdc]">{{ $business->addressOneLine() }}</li>
                    </ul>
                </div>
            </div>
            @if ($newsletter)
                <div class="border-t border-white/10 pt-6 lg:ml-auto lg:border-0 lg:pt-0">
                    @include('site.partials.newsletter')
                </div>
            @endif
        </div>
        <div @class(['flex-col gap-3 border-t border-white/10 pt-5 text-caption font-medium text-on-deep-soft lg:flex-row lg:items-center lg:justify-between', 'flex' => $phoneLegal, 'hidden lg:flex' => ! $phoneLegal])>
            <p>© {{ now()->year }} {{ $business->name() }}</p>
            <ul class="flex flex-wrap gap-x-5 gap-y-1">
                <li><a href="{{ route('legal', 'terms') }}" class="hover:text-white">Rental terms</a></li>
                <li><a href="{{ route('legal', 'privacy') }}" class="hover:text-white">Privacy</a></li>
                <li><a href="{{ route('legal', 'cancellation') }}" class="hover:text-white">Cancellation</a></li>
                <li>Payments secured by Stripe</li>
            </ul>
        </div>
    </div>
</footer>
