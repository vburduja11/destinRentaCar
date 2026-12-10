{{-- Operations › Documents (Figma A15 397:4994). --}}
@php
    use App\Filament\Pages\DocumentsLibrary;
    use App\Support\LocalTime;
    $rows = $this->rows();
    $chip = 'inline-flex h-9 items-center rounded-full border px-3.5 text-label-s font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
    $btn = 'inline-flex h-9 items-center rounded-full border-[1.5px] border-border-strong bg-surface px-3.5 text-label-s font-medium text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
@endphp
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Document type">
            @foreach (DocumentsLibrary::TYPES as $key => [$label])
                <button type="button" wire:click="$set('type', '{{ $key }}')" aria-pressed="{{ $type === $key ? 'true' : 'false' }}"
                    @class([$chip, 'border-ink bg-ink text-white' => $type === $key, 'border-border-strong bg-surface text-ink hover:bg-subtle' => $type !== $key])>{{ $label }}</button>
            @endforeach
        </div>
        <label for="doc-search" class="sr-only">Search documents</label>
        <input id="doc-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Booking #, document # or customer"
            class="ms-auto h-9 w-64 rounded-full border-[1.5px] border-border-strong bg-surface px-3.5 text-label-s text-ink placeholder:text-ink-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
    </div>

    <section class="drc-card overflow-hidden" aria-label="Documents">
        @if ($rows->isEmpty())
            <p class="px-5 py-10 text-center text-admin-body text-ink-secondary">No documents yet. They are issued from each booking.</p>
        @else
            <ul>
                @foreach ($rows as $d)
                    <li wire:key="doc-{{ $d->id }}" class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-border px-5 py-3 first:border-t-0">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-error-bg text-error" aria-hidden="true"><x-filament::icon icon="drc-documents" class="size-5" /></span>
                        <span class="flex min-w-56 flex-1 flex-col">
                            <span class="text-admin-body font-medium text-ink">{{ $d->kind->title() }} {{ $d->number }}</span>
                            <span class="text-label-s text-ink-secondary">{{ str($d->kind->slug())->replace('-', ' ')->ucfirst() }} · v{{ $d->version }}</span>
                        </span>
                        <x-booking-link :number="$d->reservation->number" class="w-28" />
                        <span class="w-40 truncate text-admin-body text-ink">{{ $d->reservation->customer?->name }}</span>
                        <span class="w-16 text-admin-body text-ink-secondary">{{ LocalTime::format($d->created_at, 'M j') }}</span>
                        <span class="flex gap-2">
                            <a class="{{ $btn }}" href="{{ route('admin.document', $d) }}" target="_blank" rel="noopener">View<span class="sr-only"> {{ $d->kind->title() }} {{ $d->number }}</span></a>
                            <a class="{{ $btn }}" href="{{ route('admin.document', ['document' => $d, 'download' => 1]) }}">Download<span class="sr-only"> {{ $d->kind->title() }} {{ $d->number }}</span></a>
                            @if (App\Domain\Emails\EmailKind::forDocument($d->kind))
                                @can('reservations.edit')
                                    <button type="button" class="{{ $btn }}" wire:click="emailDocument({{ $d->id }})" wire:loading.attr="disabled">Email<span class="sr-only"> {{ $d->kind->title() }} {{ $d->number }} to the renter</span></button>
                                @endcan
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    <p class="flex items-center gap-2 text-label-s text-ink-secondary"><x-filament::icon icon="drc-alert" class="size-4" />Regenerate from the booking makes a new version; license and insurance photos never appear in PDFs or emails.</p>
</x-filament-panels::page>
