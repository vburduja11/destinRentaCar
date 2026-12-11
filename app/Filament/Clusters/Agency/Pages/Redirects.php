<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Agency\Redirects as RedirectStore;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Models\Redirect;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Agency › Redirects: old path → new URL, 301 or 302, with hit counts. */
class Redirects extends AgencyPage
{
    protected string $view = 'filament.agency.redirects';

    protected static ?string $title = 'Redirects';

    protected static ?string $slug = 'redirects';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    /** Pre-filled from the 404 log ("Create redirect"). */
    #[Url(as: 'from')]
    public string $from = '';

    public string $to = '';

    public int $status = 301;

    public ?int $editing = null;

    /** @return Collection<int, Redirect> */
    public function redirects(): Collection
    {
        return Redirect::query()->orderByDesc('updated_at')->get();
    }

    public function edit(int $id): void
    {
        $r = Redirect::query()->findOrFail($id);
        [$this->editing, $this->from, $this->to, $this->status] = [$r->id, $r->from_path, $r->to_url, $r->status];
    }

    public function save(): void
    {
        $this->validate([
            'from' => ['required', 'string', 'max:255', 'starts_with:/'],
            'to' => ['required', 'string', 'max:500', 'regex:#^(/|https?://)#'],
            'status' => ['required', 'in:301,302'],
        ], ['from.starts_with' => 'Start with / (for example /old-page).', 'to.regex' => 'Start with / or https://.']);
        try {
            app(RedirectStore::class)->save($this->from, $this->to, $this->status, auth()->id(), $this->editing ? Redirect::query()->find($this->editing) : null);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['from' => collect($e->errors())->flatten()->first()]);
        }
        Notification::make()->success()->title($this->editing ? 'Redirect updated' : 'Redirect added')->send();
        $this->cancel();
    }

    public function delete(int $id): void
    {
        Redirect::query()->whereKey($id)->first()?->delete();
        RedirectStore::flush();
        Notification::make()->success()->title('Redirect removed')->send();
    }

    public function cancel(): void
    {
        [$this->editing, $this->from, $this->to, $this->status] = [null, '', '', 301];
        $this->resetValidation();
    }
}
