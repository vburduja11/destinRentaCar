{{-- Agency › Search settings. --}}
<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap items-center gap-4">
            <x-filament::button type="submit" size="lg">Save search settings</x-filament::button>
            @foreach (['/robots.txt', '/sitemap.xml', '/llms.txt', '/llms-full.txt'] as $path)
                <a href="{{ url($path) }}" target="_blank" rel="noopener" class="text-label-m font-medium text-gulf-deep hover:underline">{{ $path }}</a>
            @endforeach
        </div>
    </form>
</x-filament-panels::page>
