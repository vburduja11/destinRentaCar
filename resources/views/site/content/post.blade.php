{{--
  A guide (/guides/{slug}) or a content page (/{slug}) from Agency › Content (SEO phase 2): breadcrumbs, H1, the
  direct answer, the markdown body (question-style H2s), FAQ blocks, the real author, dates and related links.
  Article + FAQPage + BreadcrumbList schema come from PublicPages/Posts.
--}}
@php
    $prose = 'mt-8 text-body-m text-ink-secondary [&_a]:font-medium [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2 [&_blockquote]:my-5 [&_blockquote]:rounded-2xl [&_blockquote]:border-l-4 [&_blockquote]:border-gulf [&_blockquote]:bg-brand-soft [&_blockquote]:px-4 [&_blockquote]:py-3 [&_h2]:mb-3 [&_h2]:mt-10 [&_h2]:text-h3 [&_h2]:font-semibold [&_h2]:text-ink [&_h3]:mt-6 [&_h3]:text-h4 [&_h3]:font-semibold [&_h3]:text-ink [&_li]:mt-1.5 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-4 [&_strong]:text-ink [&_table]:mt-5 [&_table]:w-full [&_td]:border-b [&_td]:border-border [&_td]:py-2 [&_th]:border-b [&_th]:border-border [&_th]:py-2 [&_th]:text-left [&_th]:text-ink [&_ul]:list-disc [&_ul]:pl-6';
    $isGuide = $post->type === \App\Models\Post::GUIDE;
    $faqs = collect($post->faqs ?? [])->filter(fn ($f) => filled($f['question'] ?? null) && filled($f['answer'] ?? null));
@endphp
<x-site::page :title="$post->title">
    <nav aria-label="Breadcrumb" class="mb-4 text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a>@if ($isGuide) <span aria-hidden="true">/</span> <a href="{{ route('guides.index') }}" class="hover:text-ink">Guides</a>@endif <span aria-hidden="true">/</span> <span aria-current="page" class="text-ink-secondary">{{ $post->title }}</span></nav>
    <article data-post>
        @if ($isGuide)<p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Guide</p>@endif
        <h1 class="mt-3 text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink text-balance lg:text-[52px] lg:leading-[56px]">{{ $post->title }}</h1>
        <p class="mt-4 flex flex-wrap items-center gap-x-2 text-body-s text-ink-muted">
            @if ($post->author)By <a href="{{ $post->author->url() }}" class="font-medium text-ink underline underline-offset-2" rel="author">{{ $post->author->name }}</a><span aria-hidden="true">·</span>@endif
            <span>Published <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->timezone('America/Chicago')->format('F j, Y') }}</time></span>
        </p>

        @if ($post->answer)
            <x-site::quick-answer :facts="false" :updated="\Carbon\CarbonImmutable::parse($post->updatedDate())">{{ $post->answer }}</x-site::quick-answer>
        @endif

        <div class="{{ $prose }}">{!! \Illuminate\Support\Str::markdown((string) $post->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>

        @if ($faqs->isNotEmpty())
            <section class="mt-12" aria-labelledby="post-faq">
                <h2 id="post-faq" class="text-h3 font-semibold text-ink">Questions people ask</h2>
                <div class="mt-4 flex flex-col gap-3">
                    @foreach ($faqs as $faq)
                        <details class="group rounded-2xl border border-border bg-surface px-5 py-4" @if ($loop->first) open @endif>
                            <summary class="cursor-pointer list-none text-label-m font-semibold text-ink">{{ $faq['question'] }}</summary>
                            <p class="mt-2 text-body-m text-ink-secondary">{{ $faq['answer'] }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($post->author)
            <aside class="mt-12 flex gap-4 rounded-[24px] border border-border bg-surface p-5" aria-label="About the author">
                @if ($post->author->photoUrl())<img src="{{ $post->author->photoUrl() }}" alt="{{ $post->author->name }}" width="64" height="64" class="size-16 shrink-0 rounded-full object-cover" loading="lazy">@endif
                <div>
                    <p class="text-label-m font-semibold text-ink"><a href="{{ $post->author->url() }}" class="hover:underline">{{ $post->author->name }}</a></p>
                    @if ($post->author->job_title)<p class="text-caption text-ink-muted">{{ $post->author->job_title }}</p>@endif
                    @if ($post->author->bio)<p class="mt-2 text-body-s text-ink-secondary">{{ \Illuminate\Support\Str::limit(strip_tags($post->author->bio), 240) }}</p>@endif
                </div>
            </aside>
        @endif

        @if ($related !== [])
            <nav class="mt-10" aria-labelledby="related-title">
                <h2 id="related-title" class="text-h4 font-semibold text-ink">Where to next?</h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($related as $link)
                        <li><a href="{{ $link['url'] }}" class="inline-flex h-10 items-center rounded-full border border-border bg-surface px-4 text-label-s font-medium text-ink hover:border-gulf">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </article>
</x-site::page>
