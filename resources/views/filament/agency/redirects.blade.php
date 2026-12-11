{{-- Agency › Redirects: add or edit, then the list with hit counts. --}}
@php
    $input = 'w-full rounded-xl border border-border bg-surface px-3.5 py-2.5 text-body-m text-ink focus:border-gulf-deep focus:ring-0';
    $rows = $this->redirects();
@endphp
<x-filament-panels::page>
    <form wire:submit="save" class="grid gap-4 rounded-2xl border border-border bg-surface p-5 shadow-sm lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_140px_auto] lg:items-end">
        <div class="flex flex-col gap-1.5">
            <label for="r-from" class="text-label-m font-semibold text-ink">Old path</label>
            <input id="r-from" type="text" wire:model="from" placeholder="/old-page" class="{{ $input }}">
            @error('from')<p class="text-caption text-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="r-to" class="text-label-m font-semibold text-ink">Send to</label>
            <input id="r-to" type="text" wire:model="to" placeholder="/cars/suv-rental or https://…" class="{{ $input }}">
            @error('to')<p class="text-caption text-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-col gap-1.5">
            <label for="r-status" class="text-label-m font-semibold text-ink">Type</label>
            <select id="r-status" wire:model="status" class="{{ $input }}"><option value="301">301 · for good</option><option value="302">302 · for now</option></select>
        </div>
        <div class="flex gap-2">
            <x-filament::button type="submit">{{ $editing ? 'Save' : 'Add redirect' }}</x-filament::button>
            @if ($editing)<x-filament::button color="gray" wire:click="cancel">Cancel</x-filament::button>@endif
        </div>
    </form>

    <section class="drc-card overflow-x-auto" aria-label="Redirects">
        @if ($rows->isEmpty())
            <p class="p-6 text-admin-body text-ink-secondary">No redirects yet. Add one above, or from the 404 log.</p>
        @else
            <table class="w-full min-w-[720px] text-left">
                <thead class="text-label-s text-ink-secondary"><tr class="border-b border-border"><th scope="col" class="px-5 py-3 font-medium">Old path</th><th scope="col" class="px-5 py-3 font-medium">Goes to</th><th scope="col" class="px-5 py-3 font-medium">Type</th><th scope="col" class="px-5 py-3 font-medium">Hits</th><th scope="col" class="px-5 py-3"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="text-admin-body text-ink">
                    @foreach ($rows as $r)
                        <tr class="border-t border-border first:border-t-0" wire:key="redirect-{{ $r->id }}">
                            <th scope="row" class="px-5 py-3 font-medium">{{ $r->from_path }}</th>
                            <td class="px-5 py-3 break-all text-ink-secondary">{{ $r->to_url }}</td>
                            <td class="px-5 py-3">{{ $r->status }}</td>
                            <td class="px-5 py-3">{{ number_format($r->hits) }}@if ($r->last_hit_at)<span class="block text-label-s text-ink-secondary">last {{ \App\Support\LocalTime::format($r->last_hit_at, 'M j') }}</span>@endif</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="edit({{ $r->id }})" class="text-label-m font-medium text-gulf-deep hover:underline">Edit</button>
                                <button type="button" wire:click="delete({{ $r->id }})" wire:confirm="Remove the redirect from {{ $r->from_path }}?" class="ml-3 text-label-m font-medium text-error hover:underline">Remove</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
