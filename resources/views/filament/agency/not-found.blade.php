{{-- Agency › 404 log: pages people asked for that do not exist. "Create redirect" opens Redirects pre-filled. --}}
@php $rows = $this->hits(); @endphp
<x-filament-panels::page>
    <section class="drc-card overflow-x-auto" aria-label="Pages not found">
        @if ($rows->isEmpty())
            <p class="p-6 text-admin-body text-ink-secondary">No 404s logged. Missing pages show up here with how often they were asked for.</p>
        @else
            <table class="w-full min-w-[720px] text-left">
                <thead class="text-label-s text-ink-secondary"><tr class="border-b border-border"><th scope="col" class="px-5 py-3 font-medium">Path</th><th scope="col" class="px-5 py-3 font-medium">Hits</th><th scope="col" class="px-5 py-3 font-medium">Last seen</th><th scope="col" class="px-5 py-3 font-medium">From</th><th scope="col" class="px-5 py-3"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="text-admin-body text-ink">
                    @foreach ($rows as $hit)
                        <tr class="border-t border-border first:border-t-0" wire:key="nf-{{ $hit->id }}">
                            <th scope="row" class="px-5 py-3 font-medium break-all">{{ $hit->path }}</th>
                            <td class="px-5 py-3">{{ number_format($hit->hits) }}</td>
                            <td class="px-5 py-3 text-ink-secondary">{{ $hit->last_seen_at ? \App\Support\LocalTime::format($hit->last_seen_at, 'M j, g:i A') : '—' }}</td>
                            <td class="px-5 py-3 max-w-[260px] truncate text-label-s text-ink-secondary">{{ $hit->referrer ?? '—' }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <a href="{{ \App\Filament\Clusters\Agency\Pages\Redirects::getUrl(['from' => $hit->path]) }}" class="text-label-m font-medium text-gulf-deep hover:underline">Create redirect</a>
                                <button type="button" wire:click="ignore({{ $hit->id }})" class="ml-3 text-label-m font-medium text-ink-secondary hover:underline">Ignore</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-filament-panels::page>
