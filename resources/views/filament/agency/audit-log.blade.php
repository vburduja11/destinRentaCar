{{-- Agency › Audit log. --}}
@php $entries = $this->entries(); $input = 'rounded-xl border border-border bg-surface px-3.5 py-2.5 text-body-m text-ink focus:border-gulf-deep focus:ring-0'; @endphp
<x-filament-panels::page>
    <div class="flex flex-wrap gap-3">
        <label class="sr-only" for="log-area">Area</label>
        <select id="log-area" wire:model.live="log" class="{{ $input }}"><option value="">Every area</option>@foreach ($this->logs() as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach</select>
        <label class="sr-only" for="log-q">Search</label>
        <input id="log-q" type="search" wire:model.live.debounce.400ms="search" placeholder="Search what changed" class="{{ $input }} min-w-[260px]">
    </div>
    <section class="drc-card overflow-x-auto" aria-label="Changes">
        <table class="w-full min-w-[820px] text-left">
            <thead class="text-label-s text-ink-secondary"><tr class="border-b border-border"><th scope="col" class="px-5 py-3 font-medium">When</th><th scope="col" class="px-5 py-3 font-medium">Who</th><th scope="col" class="px-5 py-3 font-medium">Area</th><th scope="col" class="px-5 py-3 font-medium">What</th></tr></thead>
            <tbody class="text-admin-body text-ink">
                @forelse ($entries as $e)
                    <tr class="border-t border-border align-top first:border-t-0" wire:key="act-{{ $e->id }}">
                        <td class="whitespace-nowrap px-5 py-3 text-ink-secondary">{{ \App\Support\LocalTime::format($e->created_at, 'M j, Y · g:i A') }}</td>
                        <td class="px-5 py-3">{{ $e->causer?->name ?? 'System' }}</td>
                        <td class="px-5 py-3 text-ink-secondary">{{ $e->log_name }}</td>
                        <td class="px-5 py-3">{{ $e->description }}@if ($e->subject_type)<span class="block text-label-s text-ink-secondary">{{ class_basename($e->subject_type) }} #{{ $e->subject_id }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-6 text-ink-secondary">Nothing logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $entries->links() }}
</x-filament-panels::page>
