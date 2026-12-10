{{-- Period chips shared by Reports and Vehicle performance. Needs $range, $from, $to (Livewire) and $p. --}}
@php($chip = 'inline-flex h-9 items-center rounded-full border px-3.5 text-label-s font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold')
<div class="flex flex-wrap items-center gap-2">
    <div class="flex flex-wrap gap-2" role="group" aria-label="Period">
        @foreach (App\Domain\Reports\ReportPeriod::PRESETS as $key => $label)
            <button type="button" wire:click="$set('range', '{{ $key }}')" aria-pressed="{{ $range === $key ? 'true' : 'false' }}"
                @class([$chip, 'border-ink bg-ink text-white' => $range === $key, 'border-border-strong bg-surface text-ink hover:bg-subtle' => $range !== $key])>{{ $label }}</button>
        @endforeach
    </div>
    @if ($range === 'custom')
        <label class="flex items-center gap-2 text-label-s text-ink-secondary">From <input type="date" wire:model.live="from" class="h-9 rounded-full border-[1.5px] border-border-strong bg-surface px-3 text-label-s text-ink"></label>
        <label class="flex items-center gap-2 text-label-s text-ink-secondary">To <input type="date" wire:model.live="to" class="h-9 rounded-full border-[1.5px] border-border-strong bg-surface px-3 text-label-s text-ink"></label>
    @endif
    <span class="text-label-s text-ink-secondary">{{ $p->localFrom->format('M j, Y') }} – {{ $p->localTo->copy()->subDay()->format('M j, Y') }}</span>
</div>
