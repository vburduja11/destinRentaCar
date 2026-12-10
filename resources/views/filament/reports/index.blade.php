{{-- Money › Reports (Figma A13 396:4852). --}}
@php
    use App\Domain\Reports\Reports;
    use App\Filament\Pages\VehiclePerformance;
    use App\Support\Money;
    $max = max(1, ...array_column($months, 'cents'));
    $total = max(1, array_sum($summary['by_source']));
    $tones = ['web' => 'bg-ink', 'phone' => 'bg-info', 'walk_in' => 'bg-brand'];
@endphp
<x-filament-panels::page>
    <div class="flex flex-wrap items-start justify-between gap-3">
        @include('filament.reports.chips')
        <a href="{{ route('admin.reports.csv', array_filter(['range' => $range, 'from' => $from, 'to' => $to])) }}"
            class="inline-flex h-12 items-center gap-2 rounded-full border-[1.5px] border-border-strong bg-surface px-6 text-button-m font-semibold text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
            Export CSV <x-filament::icon icon="drc-arrow-right-ink" class="size-4" />
        </a>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="flex flex-col gap-1 rounded-[24px] bg-brand-soft px-5 py-5"><span class="text-[40px] font-semibold leading-none text-gulf-deep">{{ Money::format($summary['revenue']) }}</span><span class="text-admin-body text-ink-secondary">Revenue</span></div>
        <div class="flex flex-col gap-1 rounded-[24px] bg-info-bg px-5 py-5"><span class="text-[40px] font-semibold leading-none text-info">{{ number_format($summary['bookings']) }}</span><span class="text-admin-body text-ink-secondary">Bookings</span></div>
        <div class="flex flex-col gap-1 rounded-[24px] bg-brand-soft/60 px-5 py-5"><span class="text-[40px] font-semibold leading-none text-ink">{{ $summary['average_days'] !== null ? rtrim(rtrim(number_format($summary['average_days'], 1), '0'), '.').' days' : '—' }}</span><span class="text-admin-body text-ink-secondary">Average trip</span></div>
        <div class="flex flex-col gap-1 rounded-[24px] bg-subtle px-5 py-5"><span class="text-[40px] font-semibold leading-none text-ink">{{ $summary['utilisation'] !== null ? $summary['utilisation'].'%' : '—' }}</span><span class="text-admin-body text-ink-secondary">Fleet utilisation</span></div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_370px]">
        <section class="drc-card flex flex-col gap-4 p-5" aria-labelledby="rev-month">
            <h2 id="rev-month" class="text-h4 font-semibold text-ink">Revenue by month</h2>
            <ol class="flex h-56 items-end gap-3" aria-label="Revenue by month">
                @foreach ($months as $m)
                    <li class="flex h-full flex-1 flex-col justify-end gap-2 text-center">
                        <span class="sr-only">{{ $m['label'] }}: {{ Money::format($m['cents']) }}</span>
                        <span @class(['block w-full rounded-t-lg', 'bg-ink' => $loop->last, 'bg-brand-soft' => ! $loop->last]) style="height: {{ max(2, round(100 * $m['cents'] / $max)) }}%" title="{{ Money::format($m['cents']) }}" aria-hidden="true"></span>
                        <span class="text-label-s text-ink-secondary" aria-hidden="true">{{ $m['label'] }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="text-label-s text-ink-secondary">Card payments, kept deposits and charges after return, minus refunds. Deposit holds are not counted.</p>
        </section>

        <section class="drc-card flex flex-col gap-4 p-5" aria-labelledby="by-source">
            <h2 id="by-source" class="text-h4 font-semibold text-ink">Bookings by source</h2>
            <ul class="flex flex-col gap-4">
                @foreach (Reports::SOURCES as $key => $label)
                    @php($pct = (int) round(100 * $summary['by_source'][$key] / $total))
                    <li class="flex flex-col gap-2">
                        <span class="flex justify-between text-admin-body text-ink"><span>{{ $label }}</span><span class="text-ink-secondary">{{ $summary['bookings'] > 0 ? $pct.'%' : '—' }}</span></span>
                        <span class="block h-2 rounded-full bg-subtle" role="presentation"><span class="block h-2 rounded-full {{ $tones[$key] }}" style="width: {{ $summary['bookings'] > 0 ? max(2, $pct) : 0 }}%"></span></span>
                    </li>
                @endforeach
            </ul>
            <a href="{{ VehiclePerformance::getUrl(array_filter(['range' => $range, 'from' => $from, 'to' => $to])) }}" class="flex items-start gap-2 text-label-s font-medium text-gulf-deep hover:underline">
                <x-filament::icon icon="drc-vehicle-performance" class="mt-0.5 size-4 shrink-0" />Vehicle performance: revenue, days rented, net per car
            </a>
        </section>
    </div>
</x-filament-panels::page>
