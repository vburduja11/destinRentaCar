<?php

namespace App\Livewire\Manage;

use App\Domain\Manage\ManageAccess;
use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Figma 01 "Find my booking" + 01b states. The "Check your email" answer is the same whether the
 * email matched or not, so nobody can learn who booked; only an unknown booking number is told apart.
 */
#[Layout('site.manage-layout')]
#[Title('Find your booking')]
class FindBooking extends Component
{
    #[Url(as: 'number', except: '')]
    public string $number = '';

    public string $email = '';

    public string $code = '';

    /** form, sent, code, too_many, not_found */
    #[Locked]
    public string $state = 'form';

    /** Honeypot: bots fill every field; people never see this one. */
    public string $website = '';

    #[Locked]
    public string $sentTo = '';

    public function mount(): void
    {
        $this->state = session('manage.expired') ? 'expired' : 'form';
    }

    public function sendLink(ManageAccess $access): void
    {
        if ($this->website !== '') {
            $this->state = 'sent';   // looks the same to a bot; nothing is sent

            return;
        }
        $reservation = $this->lookup($access);
        if ($this->state === 'too_many' || $this->state === 'not_found') {
            return;
        }
        if ($reservation !== null) {
            $access->sendLink($reservation);
        }
        $this->state = 'sent';
    }

    public function sendCode(ManageAccess $access): void
    {
        if ($this->website !== '') {
            $this->state = 'code';

            return;
        }
        $reservation = $this->lookup($access);
        if ($this->state === 'too_many' || $this->state === 'not_found') {
            return;
        }
        if ($reservation !== null) {
            $access->sendCode($reservation);
        }
        $this->code = '';
        $this->state = 'code';
    }

    public function verify(ManageAccess $access): void
    {
        $key = 'manage-code-try:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->state = 'too_many';

            return;
        }
        RateLimiter::hit($key, ManageAccess::CODE_MINUTES * 60);

        $reservation = Reservation::query()->with('customer')->firstWhere('number', ManageAccess::normalise($this->number));
        $emailMatches = $reservation !== null && mb_strtolower(trim($this->email)) === mb_strtolower((string) $reservation->customer?->email);
        if ($reservation === null || ! $emailMatches || ! $access->checkCode($reservation, $this->code)) {
            $this->addError('code', 'That code did not work. Check the email, or send a new code.');

            return;
        }

        session()->regenerate();
        $access->grant($reservation);
        $this->redirectRoute('manage.dashboard', $reservation->number);
    }

    public function startOver(): void
    {
        $this->reset('code', 'sentTo');
        $this->resetErrorBag();
        $this->state = 'form';
    }

    private function lookup(ManageAccess $access): ?Reservation
    {
        $this->resetErrorBag();
        $this->validate([
            'number' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:160'],
        ], [
            'number.required' => 'Enter your booking number. It starts with DRC.',
            'email.required' => 'Enter the email you booked with.',
            'email.email' => 'Enter the email you booked with.',
        ]);

        $ip = (string) request()->ip();
        if ($access->tooManyTries($ip)) {
            $this->state = 'too_many';

            return null;
        }
        $reservation = $access->find($this->number, $this->email, $ip);
        if ($reservation === null && ! $access->exists($this->number)) {
            $this->state = 'not_found';

            return null;
        }
        $this->number = ManageAccess::normalise($this->number);
        $this->sentTo = $this->email;

        return $reservation;
    }

    public function render(): View
    {
        return view('livewire.manage.find', ['business' => app(BusinessIdentity::class)]);
    }
}
