{{-- /cars: every car type as a photo card. The only price is "from", worked out from the cars in stock (owner, Dec 10). --}}
@php
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $all = $facts->fromPriceInStock($classesAll);
@endphp
<x-site::page title="Cars" wide>
    <div class="mx-auto max-w-[1440px] px-4 pt-2 lg:px-10 lg:pt-6">
        <nav aria-label="Breadcrumb" class="mb-3 px-1 text-caption text-ink-muted lg:px-10"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <span aria-current="page">Cars</span></nav>
        <section data-index-hero class="flex max-w-[880px] flex-col px-1 pt-4 lg:px-10 lg:pt-10" aria-labelledby="cars-title">
            <p class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-soft px-3.5 py-2 text-label-s font-medium text-gulf-deep lg:text-label-m"><x-site-car class="size-4" aria-hidden="true" />Destin · Miramar Beach · 30A</p>
            <h1 id="cars-title" class="mt-4 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:mt-5 lg:text-[56px] lg:leading-[60px]">Cars, vans and golf carts <span class="text-gulf-deep">for rent in Destin, FL</span></h1>
            <p class="mt-4 max-w-[640px] text-body-m text-ink-secondary lg:text-body-l">From a sedan for two to a van for the whole family. Pick a type to see the cars.</p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-site::button :href="route('book')" size="lg">Check availability</x-site::button>
                @if ($business->phone())
                    <a href="tel:{{ $business->phoneE164() }}" class="drc-press inline-flex h-[52px] items-center justify-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle"><x-site-phone class="size-5 text-gulf-deep" aria-hidden="true" />Call or text {{ $business->phone() }}</a>
                @endif
            </div>
        </section>
    </div>

    <div class="mx-auto flex max-w-[1440px] flex-col gap-14 px-5 pb-20 pt-12 lg:gap-20 lg:px-20 lg:pt-16">
        <section aria-label="Car types">
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-5">
                @foreach ($types as $type)
                    @php $photo = $type['classes']->first(fn ($c) => $c->photoPath())?->photoPath(); @endphp
                    <li data-type-card x-reveal style="--i: {{ $loop->index % 4 }}" class="group relative flex flex-col overflow-hidden rounded-[28px] border border-border bg-surface transition-colors duration-quick ease-standard hover:border-gulf">
                        <div class="aspect-[695/443] overflow-hidden bg-brand-soft">
                            @if ($photo)<x-site::photo :path="$photo" alt="" width="695" height="443" loading="lazy" class="size-full object-cover transition-transform duration-smooth ease-standard group-hover:scale-[1.04]" />@endif
                        </div>
                        <div class="flex flex-1 items-end justify-between gap-3 p-5">
                            <div class="flex min-w-0 flex-col gap-1">
                                <a href="{{ route('cars.show', $type['slug']) }}" class="text-h4 font-semibold text-ink after:absolute after:inset-0">{{ str_replace(' Rental', '', $type['label']) }}</a>
                                <span class="text-body-s text-ink-secondary">{{ $type['classes']->pluck('name')->join(', ', ' or ') }}</span>
                                @if ($type['from'])<span class="mt-1 text-label-m text-ink">From <strong class="font-semibold">{{ $type['from'] }}</strong> <span class="text-ink-secondary">a day</span></span>@endif
                            </div>
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep transition-colors duration-quick group-hover:bg-gulf group-hover:text-ink" aria-hidden="true"><x-site-arrow-right class="size-4" /></span>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start lg:gap-14" aria-labelledby="answer-title" x-reveal>
            <div class="flex flex-col gap-3">
                <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Quick answer</p>
                <h2 id="answer-title" class="text-[28px] font-semibold leading-[34px] tracking-[-0.03em] text-ink lg:text-[36px] lg:leading-[42px]">What you can rent</h2>
            </div>
            <div class="[&_[data-quick-answer]]:mt-0">
                <x-site::quick-answer>{{ $facts->name() }} rents {{ $classesAll->count() }} kinds of vehicle{{ $all ? ' from '.$all.' a day' : '' }}. Pick up free at our office at {{ $facts->address() }}{{ $airports->isNotEmpty() ? ', at '.$airports->map(fn ($l) => strtoupper($l->code))->join(', ', ' and ').' '.\Illuminate\Support\Str::plural('airport', $airports->count()) : '' }}, or have it brought to your hotel, home or vacation rental.</x-site::quick-answer>
                <x-site::last-updated :updated="$updated" />
            </div>
        </section>
    </div>

    @include('site.info.cta')
</x-site::page>
