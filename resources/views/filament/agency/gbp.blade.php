{{-- Agency › Google Business Profile: checklist and the exact text to copy from the site. --}}
@php $c = $this->copy(); $items = $this->items(); @endphp
<x-filament-panels::page>
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form wire:submit="save" class="flex flex-col gap-4 rounded-2xl border border-border bg-surface p-5 shadow-sm">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="text-label-m font-semibold text-ink">Checklist</h2>
                <p class="text-label-s text-ink-secondary">{{ count(array_intersect(array_keys($items), $done)) }} of {{ count($items) }} done</p>
            </div>
            <ul class="flex flex-col gap-1" role="list">
                @foreach ($items as $key => $label)
                    <li><label class="flex cursor-pointer items-start gap-3 rounded-xl px-2 py-2 hover:bg-subtle"><input type="checkbox" value="{{ $key }}" wire:model="done" class="mt-0.5 size-5 rounded border-border-strong text-gulf-deep focus:ring-gulf-deep"><span class="text-admin-body text-ink">{{ $label }}</span></label></li>
                @endforeach
            </ul>
            <div><x-filament::button type="submit">Save checklist</x-filament::button></div>
        </form>

        <section class="flex flex-col gap-4 rounded-2xl border border-border bg-surface p-5 shadow-sm" aria-labelledby="copy-title">
            <h2 id="copy-title" class="text-label-m font-semibold text-ink">Copy exactly as on the website</h2>
            <dl class="grid gap-3 text-admin-body">
                @foreach (['Name' => $c['name'], 'Address' => $c['address'], 'Phone' => $c['phone'], 'Website' => $c['website'], 'Booking link' => $c['booking']] as $k => $v)
                    <div><dt class="text-label-s text-ink-secondary">{{ $k }}</dt><dd class="select-all font-medium text-ink">{{ $v ?? 'Not set in Business details' }}</dd></div>
                @endforeach
                <div><dt class="text-label-s text-ink-secondary">Hours</dt><dd class="text-ink">@forelse ($c['hours'] as [$day, $time]){{ $day }}: {{ $time }}<br>@empty Not set in Business hours @endforelse</dd></div>
                <div><dt class="text-label-s text-ink-secondary">Services</dt><dd class="text-ink">{{ implode(' · ', $c['services']) }}@if ($c['airports'])<br>Airport delivery: {{ implode(', ', $c['airports']) }}@endif<br>Delivery to hotels, homes and vacation rentals</dd></div>
                <div><dt class="text-label-s text-ink-secondary">Review link</dt><dd class="text-ink">{{ $c['review'] ? 'Set' : 'Not set: copy it from the profile ("Ask for reviews") into Search settings.' }}</dd></div>
            </dl>
            <h3 class="pt-2 text-label-m font-semibold text-ink">Q&amp;A to add (from the FAQ)</h3>
            <ol class="flex list-decimal flex-col gap-2 pl-5 text-admin-body text-ink">
                @foreach ($c['questions'] as $faq)<li><span class="font-medium">{{ $faq->question }}</span><br><span class="text-ink-secondary">{{ $faq->answer }}</span></li>@endforeach
            </ol>
        </section>
    </div>
</x-filament-panels::page>
