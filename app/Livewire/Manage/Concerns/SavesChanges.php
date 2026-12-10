<?php

namespace App\Livewire\Manage\Concerns;

use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\ChangeQuote;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Payments\PaymentGateway;
use App\Models\BookingChange;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/** Saving a change: paid in full on the booking card, with 3-D Secure in the browser when the bank asks. */
trait SavesChanges
{
    public bool $busy = false;

    protected function saveChange(ChangeQuote $quote): void
    {
        try {
            ['change' => $change, 'clientSecret' => $secret] = app(BookingChanges::class)->save($quote);
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());

            return;
        }
        if ($secret !== null) {
            $this->dispatch('change-needs-auth', secret: $secret, change: $change->id);

            return;
        }
        $this->finish($change);
    }

    /** Called by the browser once 3-D Secure is done (or abandoned): the server asks Stripe, never trusting the page. */
    public function confirmed(int $changeId): void
    {
        $change = BookingChange::query()->where('reservation_id', $this->booking()->id)->findOrFail($changeId);
        $this->finish(app(BookingChanges::class)->refresh($change));
    }

    public function stripeKey(): ?string
    {
        return app(PaymentGateway::class)->publishableKey();
    }

    private function finish(BookingChange $change): void
    {
        $message = match ($change->status) {
            ChangeStatus::Applied => match (true) {
                $change->difference_cents > 0 => 'Done. '.Money::format($change->difference_cents).' was charged and your booking is updated.',
                $change->difference_cents < 0 => 'Done. '.Money::format(-$change->difference_cents).' is on its way back to your card.',
                default => 'Done. Your booking is updated.',
            },
            ChangeStatus::Requested => 'Request sent. Our team confirms it by email.',
            ChangeStatus::PendingPayment => null,
            default => null,
        };
        if ($change->status === ChangeStatus::Failed) {
            $this->addError('change', 'Your card was declined, so nothing changed. Call us and we will help.');

            return;
        }
        if ($message === null) {
            $this->addError('change', 'The bank did not finish the check, so nothing changed yet. Try again.');

            return;
        }
        session()->flash('manage.notice', $message);
        $this->redirectRoute('manage.dashboard', $this->number);
    }
}
