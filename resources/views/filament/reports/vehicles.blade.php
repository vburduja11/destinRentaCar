{{-- Money › Vehicle performance. --}}
@php($money = fn (int $c) => App\Support\Money::format($c))
<x-filament-panels::page>
    @include('filament.reports.chips')
    <section class="drc-card overflow-x-auto" aria-label="Vehicle performance">
        <table class="w-full min-w-[760px] text-left">
            <thead class="text-label-s text-ink-secondary">
                <tr class="border-b border-border">
                    <th scope="col" class="px-5 py-3 font-medium">Car</th>
                    <th scope="col" class="px-3 py-3 font-medium">Status</th>
                    <th scope="col" class="px-3 py-3 text-right font-medium">Trips</th>
                    <th scope="col" class="px-3 py-3 text-right font-medium">Days rented</th>
                    <th scope="col" class="px-3 py-3 text-right font-medium">Revenue</th>
                    <th scope="col" class="px-3 py-3 text-right font-medium">Costs</th>
                    <th scope="col" class="px-3 py-3 text-right font-medium">Net</th>
                    <th scope="col" class="px-5 py-3 text-right font-medium">Net per day</th>
                </tr>
            </thead>
            <tbody class="text-admin-body text-ink">
                @forelse ($rows as $v)
                    <tr class="border-t border-border first:border-t-0" wire:key="v-{{ $v['id'] }}">
                        <th scope="row" class="px-5 py-3 font-medium"><a class="hover:underline" href="{{ App\Filament\Resources\Vehicles\VehicleResource::getUrl('view', ['record' => $v['id']]) }}">{{ $v['unit'] }}</a><span class="block text-label-s font-normal text-ink-secondary">{{ $v['car'] }}</span></th>
                        <td class="px-3 py-3 text-ink-secondary">{{ $v['status'] }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ $v['bookings'] }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ $v['days'] }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ $money($v['revenue']) }}</td>
                        <td class="px-3 py-3 text-right tabular-nums">{{ $money($v['costs']) }}</td>
                        <td @class(['px-3 py-3 text-right font-semibold tabular-nums', 'text-error' => $v['net'] < 0])>{{ $money($v['net']) }}</td>
                        <td class="px-5 py-3 text-right tabular-nums text-ink-secondary">{{ $v['per_day'] !== null ? $money($v['per_day']) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-ink-secondary">No cars yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    <p class="text-label-s text-ink-secondary">Trips and days count rentals picked up in the period. Revenue is money in minus refunds on each car's bookings; costs are those logged on the car in Fleet.</p>
</x-filament-panels::page>
