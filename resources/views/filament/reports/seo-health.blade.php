{{-- Agency › SEO health: one row per public page, its problems or "OK", and the name/address/phone check. --}}
<x-filament-panels::page>
    @if (! $checked)
        <section class="drc-card p-6 text-admin-body text-ink-secondary">No check has run yet. Press “Run check now”.</section>
    @else
        <section @class(['drc-card flex items-center gap-3 p-5 text-admin-body', 'text-ink' => $issues === 0, 'text-error' => $issues > 0])>
            <x-filament::icon :icon="$issues === 0 ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'" class="size-6 shrink-0" />
            <p class="font-medium">{{ $issues === 0 ? 'All clear: '.$pages->count().' pages, no problems found.' : $issues.' '.str('problem')->plural($issues).' on '.$pages->filter(fn ($p) => $p['issues'] !== [])->count().' of '.$pages->count().' pages.' }}</p>
        </section>
        @if ($nap !== [])
            <section class="drc-card overflow-x-auto" aria-labelledby="nap-title">
                <h2 id="nap-title" class="px-5 pt-4 text-label-m font-semibold text-ink">Name, address and phone (local SEO)</h2>
                <p class="px-5 pt-1 text-label-s text-ink-secondary">Must read exactly as in Settings › Business details everywhere.</p>
                <table class="mt-2 w-full min-w-[560px] text-left">
                    <thead class="text-label-s text-ink-secondary"><tr class="border-b border-border"><th scope="col" class="px-5 py-2 font-medium">Where</th><th scope="col" class="px-5 py-2 font-medium">Name</th><th scope="col" class="px-5 py-2 font-medium">Address</th><th scope="col" class="px-5 py-2 font-medium">Phone</th></tr></thead>
                    <tbody class="text-admin-body">
                        @foreach ($nap as $row)
                            <tr class="border-t border-border first:border-t-0">
                                <th scope="row" class="px-5 py-2.5 font-medium text-ink"><a class="hover:underline" href="{{ $row['url'] }}" target="_blank" rel="noopener">{{ $row['source'] }}</a></th>
                                @foreach (['name', 'address', 'phone'] as $k)
                                    <td @class(['px-5 py-2.5', 'text-ink-secondary' => $row[$k], 'font-medium text-error' => ! $row[$k]])>{{ $row[$k] ? 'Matches' : 'Missing or different' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
        <section class="drc-card overflow-x-auto" aria-label="Pages checked">
            <table class="w-full min-w-[720px] text-left">
                <thead class="text-label-s text-ink-secondary">
                    <tr class="border-b border-border">
                        <th scope="col" class="px-5 py-3 font-medium">Page</th>
                        <th scope="col" class="px-5 py-3 font-medium">Result</th>
                    </tr>
                </thead>
                <tbody class="text-admin-body text-ink">
                    @foreach ($pages as $p)
                        <tr class="border-t border-border align-top first:border-t-0" wire:key="seo-{{ md5($p['url']) }}">
                            <th scope="row" class="px-5 py-3 font-medium">
                                <a class="hover:underline" href="{{ $p['url'] }}" target="_blank" rel="noopener">{{ $p['url'] }}</a>
                                <span class="block text-label-s font-normal text-ink-secondary">{{ $p['title'] }}</span>
                            </th>
                            <td class="px-5 py-3">
                                @if ($p['issues'] === [])
                                    <span class="text-ink-secondary">OK</span>
                                @else
                                    <ul class="flex flex-col gap-1 text-error">
                                        @foreach ($p['issues'] as $issue)<li>{{ $issue }}</li>@endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-filament-panels::page>
