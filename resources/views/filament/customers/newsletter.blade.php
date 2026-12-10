{{-- Fleet & customers › Newsletter: one row per signup, newest first. --}}
<x-filament-panels::page>
    <section class="drc-card overflow-x-auto" aria-label="Newsletter signups">
        <table class="w-full min-w-[640px] text-left">
            <thead class="text-label-s text-ink-secondary">
                <tr class="border-b border-border">
                    <th scope="col" class="px-5 py-3 font-medium">Email</th>
                    <th scope="col" class="px-3 py-3 font-medium">Status</th>
                    <th scope="col" class="px-3 py-3 font-medium">Signed up</th>
                    <th scope="col" class="px-5 py-3 font-medium">Page</th>
                </tr>
            </thead>
            <tbody class="text-admin-body text-ink">
                @forelse ($this->rows() as $s)
                    <tr class="border-t border-border first:border-t-0" wire:key="nl-{{ $s->id }}">
                        <th scope="row" class="px-5 py-3 font-medium">{{ $s->email }}</th>
                        <td @class(['px-3 py-3', 'text-ink' => $s->isActive(), 'text-ink-secondary' => ! $s->isActive()])>{{ $s->status() }}</td>
                        <td class="px-3 py-3 tabular-nums text-ink-secondary">{{ \App\Support\LocalTime::format($s->created_at, 'M j, Y') }}</td>
                        <td class="px-5 py-3 text-ink-secondary">{{ $s->source ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-ink-secondary">No signups yet. The form is in the website footer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-filament-panels::page>
