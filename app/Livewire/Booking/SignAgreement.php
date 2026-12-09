<?php

namespace App\Livewire\Booking;

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Agreements\AgreementSigning;
use App\Domain\Settings\BusinessIdentity;
use App\Http\Controllers\Payments\BookingController;
use App\Models\Agreement;
use App\Models\Reservation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Booking step 7 · Rental agreement (Figma 316:1768). Reached by a signed link after payment; the renter
 * initials the four key terms, draws a signature and consents to e-signing. Read-only once signed.
 *
 * @property-read Reservation $reservation
 * @property-read Agreement|null $agreement
 */
#[Layout('site.booking-layout')]
class SignAgreement extends Component
{
    #[Locked]
    public string $number;

    /** @var array<string, string> */
    public array $initials = [];

    /** @var list<list<array{0: float|int, 1: float|int}>> */
    public array $signature = [];

    public bool $consent = false;

    public function mount(string $number): void
    {
        $this->number = Reservation::query()->where('number', $number)->firstOrFail()->number;
        abort_if($this->agreement === null, 404);
    }

    #[Computed]
    public function reservation(): Reservation
    {
        return Reservation::query()->with(['vehicleClass', 'customer', 'pickupLocation', 'returnLocation'])->where('number', $this->number)->firstOrFail();
    }

    #[Computed]
    public function agreement(): ?Agreement
    {
        return AgreementIssuer::current($this->reservation);
    }

    public function renterInitials(): string
    {
        return AgreementSigning::initialsFor($this->reservation->customer?->name) ?: 'OK';
    }

    /** Tap to initial a key term; tap again to undo. */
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

    public function sign(AgreementSigning $signing): void
    {
        $agreement = $this->agreement;
        if ($agreement === null || $agreement->isSigned()) {
            return;
        }

        $this->validate(AgreementSigning::initialsRules() + [
            'signature' => ['required', 'array', AgreementSigning::signatureRule()],
            'consent' => ['accepted'],
        ], AgreementSigning::initialsMessages() + [
            'signature.required' => 'Sign in the box with your finger or mouse.',
            'consent.accepted' => 'Tick the box to agree to sign electronically.',
        ]);

        $signing->signOnline($agreement, $this->initials, $this->signature, request()->ip(), request()->userAgent());

        $this->redirect(BookingController::confirmationUrl($this->reservation));
    }

    public function render(BusinessIdentity $business, AgreementSigning $signing): View
    {
        return view('livewire.booking.sign-agreement', [
            'business' => $business,
            'mayWait' => $signing->mayWaitForPickup($this->reservation),
            'confirmationUrl' => BookingController::confirmationUrl($this->reservation),
        ])->title('Sign your rental agreement · '.$business->name());
    }
}
