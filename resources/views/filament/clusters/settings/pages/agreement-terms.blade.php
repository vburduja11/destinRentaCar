{{-- Settings › Rental terms: versions, the editor and a live preview. --}}
@php use App\Support\LocalTime; @endphp
<x-filament-panels::page>
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="drc-card flex flex-col gap-4 p-5" aria-labelledby="terms-editor">
            <h2 id="terms-editor" class="text-h4 font-semibold text-ink">Wording</h2>
            <p class="text-label-s text-ink-secondary">Markdown. Rule values fill in by themselves: {min_age}, {max_days}, {business_name}, {business_phone}. The Florida insurance notice (§ 627.7263) must stay word for word. Have a Florida attorney review changes.</p>
            @if ($this->canEdit())
                <textarea wire:model.live.debounce.600ms="body" rows="18" aria-label="Rental terms (Markdown)" class="rounded-[14px] border-[1.5px] border-border-strong bg-surface px-4 py-3 font-mono text-[13px] leading-6 text-ink focus:border-ink focus:outline-none"></textarea>
                @error('body')<p class="text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                <div><x-filament::button wire:click="saveVersion">Save as new version</x-filament::button></div>
            @endif
            <h3 class="pt-2 text-label-m font-semibold text-ink">Preview</h3>
            <div class="drc-terms max-h-[520px] overflow-y-auto rounded-[14px] bg-subtle px-5 py-4 text-admin-body text-ink" tabindex="0" role="region" aria-label="Preview">{!! $this->preview() !!}</div>
        </section>

        <section class="drc-card flex flex-col p-5" aria-labelledby="terms-versions">
            <h2 id="terms-versions" class="pb-2 text-h4 font-semibold text-ink">Versions</h2>
            @foreach ($this->versions() as $v)
                <div wire:key="v-{{ $v->id }}" class="flex items-center gap-3 border-border py-3 [&:not(:last-child)]:border-b">
                    <div class="min-w-0 flex-1">
                        <p class="text-label-m font-medium text-ink">Version {{ $v->version }}</p>
                        <p class="text-caption text-ink-secondary">Saved {{ LocalTime::format($v->created_at, 'M j, Y') }}{{ $v->author ? ' by '.$v->author->name : '' }}{{ $v->approved_at ? ' · approved '.LocalTime::format($v->approved_at, 'M j').' by '.$v->approver?->name : '' }}</p>
                    </div>
                    @if ($v->isApproved())
                        <x-status-badge tone="success" label="Approved" />
                    @elseif ($this->canApprove())
                        <x-filament::button size="sm" wire:click="approve({{ $v->id }})" wire:confirm="Approve version {{ $v->version }} of the rental terms?">Approve</x-filament::button>
                    @else
                        <x-status-badge tone="warning" label="Owner to approve" />
                    @endif
                </div>
            @endforeach
        </section>
    </div>
</x-filament-panels::page>
