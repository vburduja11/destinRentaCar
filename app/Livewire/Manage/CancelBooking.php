<?php

namespace App\Livewire\Manage;

use App\Domain\Manage\Cancellation;
use App\Domain\Payments\SavedCard;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Livewire\Manage\Concerns\LoadsBooking;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Figma 336:876 "06 Cancel booking" (mobile sheet 337:1506): the refund is shown before the renter confirms. */
#[Layout('site.manage-layout')]
#[Title('Cancel your booking')]
class CancelBooking extends Component
{
    use ShowsGatewayErrors;

    protected string $gatewayErrorField = 'cancel';

    use LoadsBooking;

    public const REASONS = ['Plans changed', 'Found another car', 'Flight changed or cancelled', 'Weather', 'Booked by mistake', 'Other'];

    public string $reason = '';

    public function mount(string $number): void
    {
        $this->number = $number;
    }

    public function cancel(Cancellation $cancellation): void
    {
        $this->validate(['reason' => ['nullable', 'in:'.implode(',', self::REASONS)]]);
        try {
            $quote = $cancellation->cancel($this->booking(), $this->reason !== '' ? $this->reason : null);
        } catch (ValidationException $e) {
            $this->addError('cancel', (string) collect($e->errors())->flatten()->first());

            return;
        }
        session()->flash('manage.notice', $quote->refundCents > 0
            ? 'Your booking is cancelled. '.Money::format($quote->refundCents).' is on its way back to your card.'
            : 'Your booking is cancelled.');
        $this->redirectRoute('manage.dashboard', $this->number);
    }

    public function render(Cancellation $cancellation): View
    {
        $r = $this->booking();

        return view('livewire.manage.cancel', [
            'r' => $r,
            'q' => $cancellation->quote($r),
            'card' => SavedCard::for($r),
            'business' => app(BusinessIdentity::class),
            'freeHours' => app(Policy::class)->get('booking.free_cancellation_hours'),
        ]);
    }
}
