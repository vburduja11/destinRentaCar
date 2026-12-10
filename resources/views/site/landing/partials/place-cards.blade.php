{{--
  Photo cards for place pages (/locations/{slug}). Used on /locations and under "More places" on each place page.
  Pass $slugs, and optionally $grid (list classes) and $tall (bigger cards).
--}}
@php
    $cards = [
        'destin-fort-walton-beach-airport-vps' => ['VPS airport', 'Destin–Fort Walton Beach', 'images/site/hero-mustang-768.webp', 768, 432],
        'northwest-florida-beaches-airport-ecp' => ['ECP airport', 'Northwest Florida Beaches', 'images/fleet/jeep-wrangler.webp', 695, 443],
        'destin-executive-airport-dts' => ['DTS airport', 'Destin Executive', 'images/fleet/ford-mustang.webp', 695, 443],
        'miramar-beach' => ['Our office', 'Miramar Beach · free pickup', 'images/fleet/chrysler-pacifica.webp', 695, 443],
        '30a' => ['30A', 'Delivered to your rental', 'images/fleet/jeep-wrangler.webp', 695, 443],
        'destin' => ['Destin', 'Delivered anywhere in town', 'images/fleet/ford-expedition-max.webp', 695, 443],
    ];
    $tall = $tall ?? false;
@endphp
<ul class="{{ $grid ?? 'grid grid-cols-2 gap-3 lg:grid-cols-5 lg:gap-4' }}">
    @foreach ($slugs as $i => $cardSlug)
        @php [$cardName, $cardSub, $cardPhoto, $cw, $ch] = $cards[$cardSlug] ?? [\App\Domain\Site\Seo\LandingPages::PLACES[$cardSlug]['name'], '', 'images/fleet/jeep-wrangler.webp', 695, 443]; @endphp
        <li data-place-card x-reveal style="--i: {{ $loop->index }}" @class(['group relative isolate flex flex-col justify-end overflow-hidden rounded-[24px] bg-gulf-800 p-4 lg:p-5', 'h-[180px] lg:h-[240px]' => ! $tall, 'h-[200px] lg:h-[300px] lg:rounded-[28px] lg:p-6' => $tall])>
            <x-site::photo :path="$cardPhoto" :width="$cw" :height="$ch" alt="" loading="lazy" class="absolute inset-0 -z-10 size-full object-cover transition-transform duration-smooth ease-standard group-hover:scale-105" />
            <div class="absolute inset-0 -z-10 bg-[linear-gradient(0deg,rgb(5_23_23/0.9)_0%,rgb(5_23_23/0.1)_70%)]" aria-hidden="true"></div>
            <span class="flex items-end justify-between gap-3">
                <span class="flex min-w-0 flex-col">
                    <a href="{{ route('locations.show', $cardSlug) }}" @class(['font-semibold text-white after:absolute after:inset-0', 'text-label-m lg:text-h4' => ! $tall, 'text-h4 lg:text-h3' => $tall])>{{ $cardName }}</a>
                    <span class="text-caption text-white/80 lg:text-body-s">{{ $cardSub }}</span>
                </span>
                @if ($tall)<span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-white/15 text-white backdrop-blur transition-colors duration-quick group-hover:bg-gulf group-hover:text-ink" aria-hidden="true"><x-site-arrow-right class="size-4" /></span>@endif
            </span>
        </li>
    @endforeach
</ul>
