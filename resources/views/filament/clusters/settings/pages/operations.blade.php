<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div><x-filament::button type="submit" size="lg">Save operations settings</x-filament::button></div>
    </form>

    <section class="drc-card flex flex-wrap items-center justify-between gap-4 p-5" aria-labelledby="smtp-test">
        <div class="flex flex-col gap-1">
            <h2 id="smtp-test" class="text-admin-body font-semibold text-ink">Email (SMTP)</h2>
            <p class="text-admin-body text-ink-secondary">Sends a test email to {{ auth()->user()?->email }} with the mail settings in use now ({{ config('mail.default') }}).</p>
        </div>
        <x-filament::button color="gray" wire:click="sendTestEmail" icon="heroicon-o-envelope">Send a test email</x-filament::button>
    </section>
</x-filament-panels::page>
