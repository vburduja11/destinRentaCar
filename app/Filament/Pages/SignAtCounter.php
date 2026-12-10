<?php

namespace App\Filament\Pages;

use App\Domain\Agreements\AgreementSigning;
use App\Models\Agreement;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/** Figma A08 "iPad · Agreement — sign at counter" (391:3011): renter initials the key terms; renter and clerk sign. */
class SignAtCounter extends Page
{
    protected static ?string $slug = 'agreements/{agreement}/sign';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.agreements.sign-at-counter';

    #[Locked]
    public int $agreementId;

    /** @var array<string, string> */
    public array $initials = [];

    /** @var list<list<array{0: float|int, 1: float|int}>> */
    public array $renterSignature = [];

    /** @var list<list<array{0: float|int, 1: float|int}>> */
    public array $clerkSignature = [];

    public bool $checkedCar = false;

    public bool $copyByEmail = false;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('agreements.view') ?? false;
    }

    public function mount(int|string $agreement): void
    {
        $model = Agreement::query()->findOrFail((int) $agreement);
        $this->agreementId = $model->id;
        if ($model->isSigned() || $model->status->value === 'voided') {
            $this->redirect(Agreements::getUrl(['agreement' => $model->id]));
        }
    }

    public function agreement(): Agreement
    {
        return Agreement::query()->with(['reservation.customer', 'reservation.vehicleClass'])->findOrFail($this->agreementId);
    }

    public function getTitle(): string
    {
        return 'Rental agreement '.$this->agreement()->number;
    }

    public function getSubheading(): HtmlString
    {
        $r = $this->agreement()->reservation;

        return new HtmlString(collect(['<a href="'.e(ReservationWorkspace::getUrl(['number' => $r->number])).'" class="font-medium text-ink underline decoration-border-strong underline-offset-4 hover:decoration-ink">#'.e($r->number).'</a>', e((string) $r->customer?->name), e((string) $r->vehicleClass?->displayName()),
            e(LocalTime::format($r->pickup_at, 'M j').' – '.LocalTime::format($r->return_at, 'M j'))])->filter()->implode(' · '));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function renterInitials(): string
    {
        return AgreementSigning::initialsFor($this->agreement()->reservation->customer?->name) ?: 'OK';
    }

    public function initial(string $key): void
    {
        if (! array_key_exists($key, AgreementSigning::KEY_TERMS)) {
            return;
        }
        if (($this->initials[$key] ?? '') !== '') {
            unset($this->initials[$key]);
        } else {
            $this->initials[$key] = $this->renterInitials();
        }
        $this->resetErrorBag('initials.'.$key);
    }

    public function finish(AgreementSigning $signing): void
    {
        $this->validate(AgreementSigning::initialsRules() + [
            'renterSignature' => ['required', 'array', AgreementSigning::signatureRule()],
            'clerkSignature' => ['required', 'array', AgreementSigning::signatureRule()],
            'checkedCar' => ['accepted'],
        ], AgreementSigning::initialsMessages() + [
            'renterSignature.required' => 'The renter signs in the box.',
            'clerkSignature.required' => 'Sign as the clerk.',
            'checkedCar.accepted' => 'The renter confirms they checked the car and the marked damage.',
        ]);

        $clerk = Auth::user();
        abort_unless($clerk instanceof User, 403);
        $agreement = $this->agreement();
        $signing->signAtCounter($agreement, $this->initials, $this->renterSignature, $this->clerkSignature, $clerk);

        Notification::make()->success()->title($agreement->number.' signed')->body('The signed copy is saved and can’t be edited.')->send();
        $this->redirect(Agreements::getUrl(['agreement' => $agreement->id]));
    }
}
