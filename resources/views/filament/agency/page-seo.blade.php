{{-- Agency › Page SEO: overrides per public page, live Google snippet preview and character counters. --}}
@php
    $pages = $this->pages();
    $page = $this->current();
    $set = $this->overridden();
    $input = 'w-full rounded-xl border border-border bg-surface px-3.5 py-2.5 text-body-m text-ink placeholder:text-ink-muted focus:border-gulf-deep focus:ring-0';
    $label = 'text-label-m font-semibold text-ink';
@endphp
<x-filament-panels::page>
    <div class="grid gap-5 lg:grid-cols-[260px_minmax(0,1fr)]">
        <nav aria-label="Pages" class="rounded-2xl border border-border bg-surface p-2 shadow-sm lg:max-h-[75vh] lg:overflow-y-auto">
            <label for="page-pick" class="sr-only">Page</label>
            <select id="page-pick" wire:model.live="pageKey" class="{{ $input }} lg:hidden">
                @foreach ($pages as $p)<option value="{{ $p->key }}">{{ $p->defaultTitle ?? $p->title }}</option>@endforeach
            </select>
            <ul class="hidden flex-col gap-0.5 lg:flex" role="list">
                @foreach ($pages as $p)
                    <li>
                        <button type="button" wire:click="$set('pageKey', '{{ $p->key }}')" @class(['flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-label-s', 'bg-brand-soft font-semibold text-ink' => $p->key === $pageKey, 'text-ink-secondary hover:bg-subtle' => $p->key !== $pageKey]) @if ($p->key === $pageKey) aria-current="page" @endif>
                            <span class="truncate">{{ parse_url($p->address(), PHP_URL_PATH) ?: '/' }}</span>
                            @if (isset($set[$p->key]))<span class="shrink-0 rounded-full bg-gulf-deep px-2 py-0.5 text-[11px] font-semibold text-white">Edited</span>@endif
                        </button>
                    </li>
                @endforeach
            </ul>
        </nav>

        @if ($page)
            <form wire:submit="save" class="flex flex-col gap-5" wire:key="form-{{ $pageKey }}"
                x-data="{
                    t: $wire.entangle('form.title'), d: $wire.entangle('form.description'), i: $wire.entangle('form.intro'),
                    dt: @js($page->defaultTitle), dd: @js($page->defaultDescription),
                    words(s) { return (s || '').trim() === '' ? 0 : (s || '').trim().split(/\s+/).length },
                }">
                <section class="rounded-2xl border border-border bg-surface p-5 shadow-sm" aria-labelledby="preview-title">
                    <h2 id="preview-title" class="text-caption font-medium uppercase tracking-[0.08em] text-gulf-deep">Google preview</h2>
                    <div class="mt-3 max-w-[600px] font-[arial,sans-serif]">
                        <p class="truncate text-[14px] text-[#202124]">{{ preg_replace('#^https?://#', '', $page->canonical) }}</p>
                        <p class="mt-1 truncate text-[20px] leading-[26px] text-[#1a0dab]" x-text="(t || dt)"></p>
                        <p class="mt-1 line-clamp-2 text-[14px] leading-[22px] text-[#4d5156]" x-text="(d || dd)"></p>
                    </div>
                </section>

                <section class="grid gap-5 rounded-2xl border border-border bg-surface p-5 shadow-sm">
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-baseline justify-between"><label for="f-title" class="{{ $label }}">Title</label><span class="text-caption" :class="(t || dt).length > 60 ? 'font-semibold text-error' : 'text-ink-muted'" x-text="(t || dt).length + ' / 60'"></span></div>
                        <input id="f-title" type="text" x-model="t" placeholder="{{ $page->defaultTitle }}" class="{{ $input }}" maxlength="70">
                        @error('form.title')<p class="text-caption text-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-baseline justify-between"><label for="f-desc" class="{{ $label }}">Meta description</label><span class="text-caption" :class="(d || dd).length > 155 || (d || dd).length < 70 ? 'font-semibold text-error' : 'text-ink-muted'" x-text="(d || dd).length + ' / 155'"></span></div>
                        <textarea id="f-desc" rows="3" x-model="d" placeholder="{{ $page->defaultDescription }}" class="{{ $input }}" maxlength="200"></textarea>
                        @error('form.description')<p class="text-caption text-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-5 lg:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="f-h1" class="{{ $label }}">H1 (visible heading)</label>
                            <input id="f-h1" type="text" wire:model="form.h1" placeholder="The page's own heading" class="{{ $input }}" maxlength="120">
                            @error('form.h1')<p class="text-caption text-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="f-og" class="{{ $label }}">Share image (1200 × 630)</label>
                            <input id="f-og" type="text" wire:model="form.og_image" placeholder="{{ str_replace(url('/').'/', '', $page->image()) }}" class="{{ $input }}">
                            @error('form.og_image')<p class="text-caption text-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="f-canonical" class="{{ $label }}">Canonical URL</label>
                            <input id="f-canonical" type="url" wire:model="form.canonical" placeholder="{{ $page->address() }}" class="{{ $input }}">
                            @error('form.canonical')<p class="text-caption text-error">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex items-center gap-3 self-end rounded-xl border border-border px-3.5 py-2.5">
                            <input type="checkbox" wire:model="form.noindex" class="size-5 rounded border-border-strong text-gulf-deep focus:ring-gulf-deep">
                            <span><span class="{{ $label }}">Hide from search (noindex)</span><span class="block text-caption text-ink-secondary">Also left out of the sitemap.</span></span>
                        </label>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-baseline justify-between"><label for="f-intro" class="{{ $label }}">Intro (direct answer, 40–60 words)</label><span class="text-caption" :class="i && (words(i) < 40 || words(i) > 60) ? 'font-semibold text-error' : 'text-ink-muted'" x-text="(i ? words(i) : {{ \App\Domain\Site\Seo\DirectAnswers::words((string) $this->defaultIntro()) }}) + ' words'"></span></div>
                        <textarea id="f-intro" rows="4" x-model="i" placeholder="{{ $this->defaultIntro() }}" class="{{ $input }}" maxlength="600"></textarea>
                        <p class="text-caption text-ink-secondary">Facts only: price, place, age, deposit. Empty = built from the settings, so it never goes out of date.</p>
                        @error('form.intro')<p class="text-caption text-error">{{ $message }}</p>@enderror
                    </div>
                </section>

                <div class="flex flex-wrap items-center gap-3">
                    <x-filament::button type="submit">Save</x-filament::button>
                    @if (isset($set[$pageKey]))<x-filament::button color="gray" wire:click="resetPage" wire:confirm="Go back to the generated title, description and intro for this page?">Use the defaults</x-filament::button>@endif
                    <a href="{{ $page->address() }}" target="_blank" rel="noopener" class="text-label-m font-medium text-gulf-deep hover:underline">Open the page</a>
                </div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
