{{-- /guides (SEO phase 2): every published guide, newest first. --}}
<x-site::page title="Guides">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Guides</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]">Getting around the <span class="text-gulf-deep">Emerald Coast</span></h1>
    <p class="mt-4 max-w-[640px] text-body-l text-ink-secondary">Local guides on airports, beach towns, golf carts and vans, from the team at {{ app(\App\Domain\Settings\BusinessIdentity::class)->name() }}.</p>
    @if ($guides->isEmpty())
        <p class="mt-10 rounded-2xl border border-border bg-surface p-8 text-center text-body-m text-ink-secondary">New guides are on the way.</p>
    @else
        <ul class="mt-10 grid gap-4 sm:grid-cols-2">
            @foreach ($guides as $guide)
                <li class="relative flex flex-col gap-2 rounded-[24px] border border-border bg-surface p-6 transition-colors hover:border-gulf">
                    <h2 class="text-h4 font-semibold text-ink"><a href="{{ $guide->url() }}" class="after:absolute after:inset-0">{{ $guide->title }}</a></h2>
                    @if ($guide->answer)<p class="text-body-s text-ink-secondary">{{ \Illuminate\Support\Str::limit($guide->answer, 160) }}</p>@endif
                    <p class="mt-auto text-caption text-ink-muted">Updated <time datetime="{{ $guide->updatedDate()->toDateString() }}">{{ $guide->updatedDate()->timezone('America/Chicago')->format('F j, Y') }}</time>@if ($guide->author) · {{ $guide->author->name }}@endif</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-site::page>
