<?php

namespace App\Livewire\Manage;

use App\Domain\Payments\BalancePayments;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Settings\BusinessIdentity;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The page the pay link opens: what is owed, paid in full by one card in Stripe's Payment Element.
 * Nothing is marked paid from the browser: the server reads the payment back from Stripe.
 */
#[Layout('site.manage-layout')]
#[Title('Pay for your booking')]
class PayBalance extends Component
{
    use LoadsBooking;
    use ShowsGatewayErrors;

    protected string $gatewayErrorField = 'payment';

    #[Locked]
    public ?string $clientSecret = null;

    public function mount(string $number, BalancePayments $balances): void
    {
        $this->number = $number;
        // Back from a bank page (redirect-based payment): check the result first.
        if (request()->query('payment_intent')) {
            $this->paid();

            return;
        }
        try {
            $this->clientSecret = $balances->owed($this->booking()) > 0 ? $balances->start($this->booking())->clientSecret : null;
        } catch (ValidationException $e) {
            $this->addError('payment', (string) collect($e->errors())->flatten()->first());
        }
    }

    /** After Stripe confirms in the browser: read every open balance payment back from Stripe. */
    public function paid(): void
    {
        $gateway = app(PaymentGateway::class);
        $recorder = app(PaymentRecorder::class);
        $r = $this->booking();
        foreach (Payment::query()->where('reservation_id', $r->id)->where('purpose', 'balance')->where('status', 'pending')->get() as $p) {
            $recorder->succeeded($gateway->retrievePaymentIntent((string) $p->stripe_payment_intent_id));
        }
        if (app(BalancePayments::class)->owed($r->fresh() ?? $r) === 0) {
            session()->flash('manage.notice', 'Thank you. Your booking is paid in full and confirmed.');
            $this->redirectRoute('manage.dashboard', $this->number);

            return;
        }
        $this->addError('payment', 'We have not received the payment yet. If your bank asked you to confirm, finish there, then reload this page.');
    }

    public function render(BalancePayments $balances): View
    {
        $r = $this->booking();

        return view('livewire.manage.pay', [
            'r' => $r,
            'owed' => $balances->owed($r),
            'amount' => Money::format($balances->owed($r)),
            'stripeKey' => app(PaymentGateway::class)->publishableKey(),
            'business' => app(BusinessIdentity::class),
        ]);
    }
}
