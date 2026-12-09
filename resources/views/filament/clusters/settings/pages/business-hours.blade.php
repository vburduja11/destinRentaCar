<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        @can('settings.edit')
            <div>
                <x-filament::button type="submit" size="lg">Save business hours</x-filament::button>
            </div>
        @endcan
    </form>
</x-filament-panels::page>
