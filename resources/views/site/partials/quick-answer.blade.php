{{--
  Direct answer (SEO phase 2): the 40–60 word answer Google and AI assistants quote, a small facts table and
  "Last updated". Text: the agency's intro for this page (Agency › Page SEO) or the one built from the settings.
  A slot, when given, replaces the generated text (older pages).
--}}
@props(['page' => null, 'facts' => true, 'updated' => null, 'id' => 'quick-answer-title'])
@php
    $answers = app(\App\Domain\Site\Seo\DirectAnswers::class);
    $current = app(\App\Domain\Site\Seo\CurrentPage::class)->page();
    $key = $page ?? $current?->key;
    $text = $current && $current->key === $key ? $answers->text($current) : ($key ? $answers->text($key) : null);
    $text = $text ?? trim((string) $slot);
    $rows = $facts && $key ? $answers->facts($key) : [];
@endphp
@if ($text !== '')
    <aside data-quick-answer {{ $attributes->class('mt-6 rounded-3xl border-[1.5px] border-gulf bg-brand-soft p-5 lg:p-7') }} aria-labelledby="{{ $id }}">
        <p id="{{ $id }}" class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Quick answer</p>
        <p data-direct-answer class="mt-2 max-w-[760px] text-body-l text-ink">{{ $text }}</p>
        @if ($rows !== [])
            <dl data-facts-table class="mt-5 grid gap-x-6 gap-y-3 border-t border-gulf/25 pt-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($rows as [$label, $value])
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-caption font-medium uppercase tracking-[0.08em] text-ink-muted">{{ $label }}</dt>
                        <dd class="text-label-m font-semibold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        <x-site::last-updated :updated="$updated" class="!mt-4" />
    </aside>
@endif
