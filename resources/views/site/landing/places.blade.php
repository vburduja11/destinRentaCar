{{-- /locations: every place page (airports and areas). --}}
<x-site::page title="Locations">
    <nav aria-label="Breadcrumb" class="text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <span aria-current="page">Locations</span></nav>
    <h1 class="mt-6 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">Where to pick up your rental car</h1>
    <x-site::quick-answer>{{ $facts->pickupOptions() }} {{ $facts->who() }}</x-site::quick-answer>
    <x-site::last-updated :updated="$updated" />
    <ul class="mt-10 grid gap-4 sm:grid-cols-2">
        @foreach ($landing->placeSlugs() as $slug)
            @php $location = $landing->location($slug); @endphp
            <li>
                <a href="{{ route('locations.show', $slug) }}" class="drc-press flex h-full flex-col gap-1 rounded-3xl border border-border bg-surface p-5 shadow-sm hover:border-gulf">
                    <span class="text-h4 font-semibold text-ink">{{ \App\Domain\Site\Seo\LandingPages::PLACES[$slug]['name'] }}</span>
                    <span class="text-body-s text-ink-secondary">{{ $location ? 'Self-service airport pickup'.(($f = $facts->feeEachWay($location)) ? ", {$f} each way" : '') : ($slug === 'miramar-beach' ? 'Our office: free pickup and return' : 'Delivery to your hotel, home or rental') }}</span>
                </a>
            </li>
        @endforeach
    </ul>
    <p class="mt-8 text-body-m text-ink-secondary">See every place and fee on <a href="{{ route('delivery') }}" class="font-medium text-ink underline underline-offset-2">delivery and pickup</a>.</p>
</x-site::page>
