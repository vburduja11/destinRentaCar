<?php

namespace App\Livewire\Manage;

use App\Domain\Deposits\DepositCards;
use App\Domain\Deposits\DepositPlanner;
use App\Domain\Payments\PaymentGateway;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * QA BUG-06: put the deposit hold on another card. Stripe's Payment Element saves the card (SetupIntent,
 * nothing charged); the server reads it back from Stripe, never from the browser.
 */
#[Layout('site.manage-layout')]
#[Title('Card for the deposit')]
class DepositCard extends Component
{
    use LoadsBooking;
    use ShowsGatewayErrors;

    protected string $gatewayErrorField = 'card';

    #[Locked]
    public ?string $clientSecret = null;

    public function mount(string $number, DepositCards $cards): void
    {
        $this->number = $number;
        if (request()->query('setup_intent')) {   // back from a bank page
            $this->saved();

            return;
        }
        try {
            $this->clientSecret = $cards->start($this->booking())->clientSecret;
        } catch (ValidationException $e) {
            $this->addError('card', (string) collect($e->errors())->flatten()->first());
        }
    }

    /** After Stripe confirms in the browser: read the SetupIntent back from Stripe. */
    public function saved(): void
    {
        $cards = app(DepositCards::class);
        $r = $this->booking();
        if ($cards->refresh($r)) {
            session()->flash('manage.notice', 'Thank you. The deposit hold will go on '.$cards->label($r->fresh() ?? $r).'.');
            $this->redirectRoute('manage.dashboard', $this->number);

            return;
        }
        $this->addError('card', 'We have not received the card yet. If your bank asked you to confirm, finish there, then reload this page.');
    }

    public function render(DepositPlanner $planner, DepositCards $cards): View
    {
        $r = $this->booking();
        $amount = $planner->amountFor($r);

        return view('livewire.manage.deposit-card', [
            'r' => $r,
            'amount' => $amount !== null ? Money::format($amount) : null,
            'current' => $cards->label($r),
            'stripeKey' => app(PaymentGateway::class)->publishableKey(),
        ]);
    }
}
