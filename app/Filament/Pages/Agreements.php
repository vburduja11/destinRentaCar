<?php

namespace App\Filament\Pages;

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Agreements\AgreementStatus;
use App\Models\Agreement;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/** Figma A08b "Agreements — list & detail" (391:3230). Read-only once signed; a change means void and reissue. */
class Agreements extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-agreements';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 6;

    protected static ?string $title = 'Agreements';

    protected static ?string $slug = 'agreements';

    protected string $view = 'filament.agreements.index';

    #[Url(as: 'agreement')]
    public ?int $selected = null;

    public string $voidReason = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('agreements.view') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = Agreement::query()->where('status', AgreementStatus::Waiting)
            ->whereHas('reservation', fn ($q) => $q->where('pickup_at', '<=', now()->addDay()))->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function getSubheading(): string
    {
        return 'Read-only once signed. A change means void and reissue a new version.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function mount(): void
    {
        $this->selected ??= request()->integer('agreement') ?: $this->list()->first()?->id;
    }

    /** @return Collection<int, Agreement> */
    public function list(): Collection
    {
        return Agreement::query()->with('reservation.customer')->latest('id')->limit(100)->get();
    }

    public function current(): ?Agreement
    {
        return $this->selected === null ? null
            : Agreement::query()->with(['reservation.customer', 'reservation.vehicleClass', 'template', 'clerk', 'voider'])->find($this->selected);
    }

    public function select(int $id): void
    {
        $this->selected = $id;
        $this->voidReason = '';
        $this->resetErrorBag();
    }

    public function canVoid(): bool
    {
        return Auth::user()?->can('agreements.void') ?? false;
    }

    public function voidAndReissue(AgreementIssuer $issuer): void
    {
        $agreement = $this->current();
        abort_if($agreement === null, 404);
        $user = Auth::user();
        abort_unless($user instanceof User && $this->canVoid(), 403);

        try {
            $next = $issuer->voidAndReissue($agreement, $this->voidReason, $user);
        } catch (AuthorizationException) {
            abort(403);
        }

        $this->dispatch('close-modal', id: 'void-agreement');
        $this->select($next->id);
        Notification::make()->success()->title($next->number.' version '.$next->version.' issued')->body('Version '.$agreement->version.' is voided and kept on file.')->send();
    }
}
