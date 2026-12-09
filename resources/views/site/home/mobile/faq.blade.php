{{-- Good to know, mobile (Figma 290:770): rows open the FAQ answer sheet (293:3465). --}}
<section id="m-faq" class="flex flex-col gap-3 pt-7" aria-labelledby="m-faq-title">
    @include('site.home.mobile.section-header', ['title' => 'Good to know', 'id' => 'm-faq-title'])
    <ul class="mx-4 flex flex-col overflow-hidden rounded-3xl bg-surface shadow-sm" x-reveal>
        @foreach ($faqs as $i => $faq)
            <li class="border-b border-border last:border-b-0">
                <button type="button" @click="$dispatch('open-sheet', { name: 'faq', index: {{ $i }} })" aria-haspopup="dialog" class="flex w-full items-center gap-3 px-4 py-3.5 text-left text-label-m font-medium text-ink transition-colors duration-quick ease-standard active:bg-subtle">
                    <span class="flex-1">{{ $faq->question }}</span><x-site-chevron-right class="size-[18px] text-ink-secondary" aria-hidden="true" />
                </button>
            </li>
        @endforeach
    </ul>
    @if (config('drc.approval_labels'))
        <p class="flex items-start gap-2 px-5 text-caption font-medium text-ink-secondary"><x-site-info class="size-4 shrink-0" aria-hidden="true" />Answers marked “Policy pending” are waiting for the owner.</p>
    @endif
</section>
