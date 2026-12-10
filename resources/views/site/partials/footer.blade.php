{{--
  10 Footer (Figma page 3:3 "Car type page · Desktop" footer, 543:2072). Desktop: brand with social circles,
  then Cars, Locations, Explore, Legal, Booking; the newsletter; the legal line. Phones: newsletter + legal line
  only (the mobile header and launcher carry the contact). Social circles only for pages the business has set.
--}}
@props(['business', 'newsletter' => true, 'phoneLegal' => true]) {{-- phoneLegal: false where the page already prints the legal line on phones (home) --}}
<footer {{ $attributes->class('bg-deepest') }}>
    <div class="mx-auto flex max-w-[1440px] flex-col gap-8 px-5 pb-10 pt-8 lg:gap-12 lg:px-20 lg:pt-20">
        <div class="hidden items-start gap-10 lg:flex">
            <div class="flex w-[330px] shrink-0 flex-col items-start gap-[18px]">
                <x-site::logo dark />
                <p class="flex items-center gap-2.5 text-body-s text-[#cfdbdc]"><x-site-map-pin class="size-[18px] text-gulf" aria-hidden="true" />{{ $business->addressOneLine() }}</p>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="flex items-center gap-2.5 text-body-s text-[#cfdbdc] hover:text-white"><x-site-phone class="size-[18px] text-gulf" aria-hidden="true" />{{ $business->phone() }}</a>
                @endif
                @if ($business->email())
                    <a href="mailto:{{ $business->email() }}" class="flex items-center gap-2.5 text-body-s text-[#cfdbdc] hover:text-white"><x-site-message class="size-[18px] text-gulf" aria-hidden="true" />{{ $business->email() }}</a>
                @endif
                @if ($business->instagramUrl() || $business->facebookUrl())
                    <div class="flex gap-2.5" aria-label="Follow us">
                        @if ($business->instagramUrl())
                            <a href="{{ $business->instagramUrl() }}" target="_blank" rel="noopener" class="flex size-10 items-center justify-center rounded-full border border-white/15 bg-white/10 text-white hover:bg-white/20" aria-label="Instagram (opens in a new tab)"><svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg></a>
                        @endif
                        @if ($business->facebookUrl())
                            <a href="{{ $business->facebookUrl() }}" target="_blank" rel="noopener" class="flex size-10 items-center justify-center rounded-full border border-white/15 bg-white/10 text-[20px] font-semibold text-white hover:bg-white/20" aria-label="Facebook (opens in a new tab)"><span aria-hidden="true">f</span></a>
                        @endif
                    </div>
                @endif
            </div>
            @php
                $landing = app(\App\Domain\Site\Seo\LandingPages::class);
                $carLinks = collect($landing->carSlugs())->mapWithKeys(fn ($s) => [str_replace(' Rental', '', \App\Domain\Site\Seo\LandingPages::CARS[$s]['label']) => route('cars.show', $s)])->all();
                $placeLinks = collect($landing->placeSlugs())->mapWithKeys(fn ($s) => [$landing->isAirport($s) ? strtoupper(\App\Domain\Site\Seo\LandingPages::PLACES[$s]['location']).' airport' : \App\Domain\Site\Seo\LandingPages::PLACES[$s]['name'] => route('locations.show', $s)])->all();
            @endphp
            @foreach ([
                'Cars' => $carLinks,
                'Locations' => $placeLinks,
                'Explore' => ['Home' => route('home'), 'Rent a Car' => route('book'), 'About' => route('home').'#why', 'How it works' => route('how-it-works'), 'FAQ' => route('faq'), 'Contact' => route('home').'#contact'],
                'Legal' => ['Rental Terms' => route('legal', 'terms'), 'Privacy' => route('legal', 'privacy'), 'Cancellation' => route('legal', 'cancellation')],
                'Booking' => ['Manage my booking' => route('booking.manage'), 'Delivery & pickup' => route('delivery'), 'Extras' => route('book')],
            ] as $heading => $links)
                <nav class="flex min-w-0 flex-1 flex-col gap-3.5" aria-label="{{ $heading }}">
                    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf">{{ $heading }}</p>
                    <ul class="flex flex-col gap-3.5">
                        @foreach ($links as $text => $href)
                            <li><a href="{{ $href }}" class="text-body-m text-[#cfdbdc] transition-colors duration-quick ease-standard hover:text-white">{{ $text }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>
        @if ($newsletter)
            @include('site.partials.newsletter')
        @endif
        <div class="hidden h-px w-full bg-white/10 lg:block"></div>
        <div @class(['flex-wrap justify-between gap-x-4 gap-y-1 text-caption font-medium text-[#a3b1b3]', 'flex' => $phoneLegal, 'hidden lg:flex' => ! $phoneLegal])>
            <p>© {{ now()->year }} {{ $business->name() }}</p>
            <p>Payments secured by Stripe</p>
        </div>
    </div>
</footer>
