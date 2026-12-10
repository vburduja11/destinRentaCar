{{-- /cars: every car type page, with its cars and "from" price. --}}
<x-site::page title="Cars">
    <nav aria-label="Breadcrumb" class="text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <span aria-current="page">Cars</span></nav>
    <h1 class="mt-6 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">Cars, vans and golf carts for rent in Destin, FL</h1>
    <x-site::quick-answer>
        {{ $facts->name() }} rents {{ $classesAll->count() }} kinds of vehicle from {{ $facts->fromPrice($classesAll) }} a day. {{ $facts->pickupOptions() }}
    </x-site::quick-answer>
    <x-site::last-updated :updated="$updated" />
    <ul class="mt-10 grid gap-4 sm:grid-cols-2">
        @foreach ($types as $type)
            <li>
                <a href="{{ route('cars.show', $type['slug']) }}" class="drc-press flex h-full flex-col gap-1 rounded-3xl border border-border bg-surface p-5 shadow-sm hover:border-gulf">
                    <span class="text-h4 font-semibold text-ink">{{ $type['label'] }}</span>
                    <span class="text-body-s text-ink-secondary">{{ $type['classes']->pluck('name')->join(', ', ' or ') }} · from {{ $type['from'] }} a day</span>
                </a>
            </li>
        @endforeach
    </ul>
    <div class="mt-10"><x-site::button :href="route('book')" size="lg">See prices for your dates</x-site::button></div>
</x-site::page>
