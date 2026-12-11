{{-- /authors/{slug} (E-E-A-T): a real person's bio and their guides. Person schema comes from Posts. --}}
<x-site::page :title="$author->name">
    <nav aria-label="Breadcrumb" class="mb-4 text-caption text-ink-muted"><a href="{{ route('home') }}" class="hover:text-ink">Home</a> <span aria-hidden="true">/</span> <a href="{{ route('guides.index') }}" class="hover:text-ink">Guides</a></nav>
    <div class="flex items-center gap-5">
        @if ($author->photoUrl())<img src="{{ $author->photoUrl() }}" alt="{{ $author->name }}" width="96" height="96" class="size-24 rounded-full object-cover">@endif
        <div>
            <h1 class="text-[36px] font-semibold leading-[40px] tracking-[-0.03em] text-ink lg:text-[48px] lg:leading-[52px]">{{ $author->name }}</h1>
            @if ($author->job_title)<p class="mt-1 text-body-m text-ink-secondary">{{ $author->job_title }}</p>@endif
        </div>
    </div>
    @if ($author->bio)
        <div class="mt-6 text-body-l text-ink-secondary [&_a]:underline [&_p]:mt-3">{!! \Illuminate\Support\Str::markdown($author->bio, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
    @endif
    @if (! empty($author->same_as))
        <ul class="mt-4 flex flex-wrap gap-3 text-label-s">
            @foreach ($author->same_as as $url)<li><a href="{{ $url }}" rel="me noopener" target="_blank" class="font-medium text-ink underline underline-offset-2">{{ parse_url($url, PHP_URL_HOST) }}</a></li>@endforeach
        </ul>
    @endif
    <h2 class="mt-12 text-h3 font-semibold text-ink">Guides by {{ $author->name }}</h2>
    <ul class="mt-4 flex flex-col gap-3">
        @foreach ($posts as $post)
            <li><a href="{{ $post->url() }}" class="text-body-l font-medium text-ink underline underline-offset-4">{{ $post->title }}</a></li>
        @endforeach
    </ul>
</x-site::page>
