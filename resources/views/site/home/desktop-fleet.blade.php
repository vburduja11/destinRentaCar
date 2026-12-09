{{--
  02 Fleet, desktop (Figma 274:1358). Filter chips, a 4-up carousel (arrows, 400 ms in-out slide,
  active dot stretches, no autoplay), and vehicle class cards that lift on hover with wheels turning.
--}}
<section id="fleet" class="mx-auto max-w-[1440px] px-20 pb-16 pt-28" aria-labelledby="fleet-title"
    x-data="{ type: 'all', index: 0, visible: {{ $classes->count() }}, perView: 4,
        get pages() { return Math.max(1, this.visible - this.perView + 1) },
        filter(t) { this.type = t; this.index = 0; this.$nextTick(() => { this.visible = this.$refs.track.querySelectorAll('[data-card]:not([hidden])').length }) },
        go(i) { this.index = Math.min(Math.max(i, 0), this.pages - 1) } }">
    <div class="flex items-end justify-between">
        <x-site::section-title id="fleet-title" eyebrow="The fleet" lead="Find your " accent="Emerald Coast" tail=" ride" />
        <div class="flex items-center gap-3">
            <a href="{{ route('book') }}" class="group flex items-center gap-1.5 rounded-full py-2 pr-3 text-label-m font-medium text-ink hover:text-gulf-deep">
                See all vehicles <x-site-arrow-right class="size-[18px] transition-transform duration-quick ease-standard group-hover:translate-x-0.5" aria-hidden="true" />
            </a>
            <button type="button" @click="go(index - 1)" :disabled="index === 0" class="drc-press flex size-[52px] items-center justify-center rounded-full border border-border-strong bg-surface text-ink hover:border-ink disabled:cursor-not-allowed disabled:opacity-40" aria-label="Previous cars" aria-controls="fleet-track">
                <x-site-chevron-left class="size-[22px]" aria-hidden="true" />
            </button>
            <button type="button" @click="go(index + 1)" :disabled="index >= pages - 1" class="drc-press flex size-[52px] items-center justify-center rounded-full bg-ink text-white hover:bg-gulf-800 disabled:cursor-not-allowed disabled:opacity-40" aria-label="Next cars" aria-controls="fleet-track">
                <x-site-chevron-right class="size-[22px]" aria-hidden="true" />
            </button>
        </div>
    </div>

    <div class="mt-8 flex flex-wrap gap-x-2.5 gap-y-2" role="group" aria-label="Filter by type" x-reveal>
        <button type="button" @click="filter('all')" :aria-pressed="type === 'all'" class="drc-press rounded-full border px-[18px] py-2.5 text-label-s font-medium" :class="type === 'all' ? 'border-ink bg-ink text-white' : 'border-border bg-surface text-ink hover:border-gulf'" aria-pressed="true">All vehicles</button>
        @foreach ($categories as $category)
            <button type="button" @click="filter('{{ $category->value }}')" :aria-pressed="type === '{{ $category->value }}'" aria-pressed="false" class="drc-press rounded-full border border-border bg-surface px-[18px] py-2.5 text-label-s font-medium text-ink hover:border-gulf" :class="type === '{{ $category->value }}' ? '!border-ink !bg-ink !text-white' : ''">{{ $category->label() }}</button>
        @endforeach
    </div>

    <div class="mt-8 overflow-hidden p-2 -m-2" @touchstart.passive="tx = $event.touches[0].clientX" @touchend="const dx = $event.changedTouches[0].clientX - tx; if (Math.abs(dx) > 40) go(index + (dx < 0 ? 1 : -1))" x-data="{ tx: 0 }">
        <div id="fleet-track" x-ref="track" class="drc-carousel-track flex gap-6" :style="`transform: translateX(calc(${-index} * (100% + 24px) / 4))`" aria-live="polite">
            @foreach ($classes as $i => $class)
                <div data-card x-reveal style="--i: {{ min($i, 3) }}" :hidden="type !== 'all' && type !== '{{ $class->category->value }}'" class="w-[calc((100%-72px)/4)] shrink-0">
                    <x-site::car-card :car="$class" class="h-full" />
                </div>
            @endforeach
        </div>
    </div>

    <div class="mt-8 flex items-center justify-between">
        <div class="flex items-center gap-1.5" aria-hidden="true">
            <template x-for="p in pages" :key="p">
                <button type="button" tabindex="-1" @click="go(p - 1)" class="drc-dot h-2 rounded-full" :class="p - 1 === index ? 'w-7 bg-ink' : 'w-2 bg-border-strong'"></button>
            </template>
        </div>
        <p class="text-body-s text-ink-muted">You book a class. The exact model is assigned at pickup.</p>
    </div>
</section>
