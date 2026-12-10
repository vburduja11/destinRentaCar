<?php

namespace App\Filament\Pages;

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\Refunds;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Figma A12 "Payments & deposits — deposits held" (396:4521). Tabs Payments, Deposits held (by expiry),
 * Refunds, Failed. Card data stays with Stripe: brand, last 4 and expiry only.
 * Placing and releasing a hold: all staff. Keeping part of it and refunds: Owner and Manager (owner, Dec 9).
 */
class PaymentsDeposits extends Page
{
    use ShowsGatewayErrors;

    protected static string|\BackedEnum|null $navigationIcon = 'drc-payments';

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Payments & deposits';

    protected static ?string $title = 'Payments & deposits';

    protected static ?string $slug = 'payments';

    protected string $view = 'filament.payments.index';

    public const TABS = ['payments' => 'Payments', 'deposits' => 'Deposits held', 'refunds' => 'Refunds', 'failed' => 'Failed'];

    #[Url]
    public string $tab = 'deposits';

    public ?int $captureId = null;

    public string $captureMode = 'part';

    public string $captureAmount = '';

    public string $captureReason = '';

    public ?int $refundId = null;

    public string $refundAmount = '';

    public string $refundReason = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('payments.view') ?? false;
    }

    /** Things waiting for someone: refunds to send, failed payments and holds expiring within a day. */
    public static function getNavigationBadge(): ?string
    {
        $n = self::toSend()->count() + self::failedPayments()->count()
            + Deposit::query()->where('status', DepositStatus::Held)->where('expires_at', '<=', now()->addDay())->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function getSubheading(): string
    {
        return 'Card data stays with Stripe. We keep only brand, last 4 and expiry.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function mount(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'deposits';
        }
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return [
            'payments' => 0,
            'deposits' => $this->held()->count(),
            'refunds' => self::toSend()->count(),
            'failed' => self::failedPayments()->count() + $this->failedDeposits()->count(),
        ];
    }

    // ── Lists ───────────────────────────────────────────────────────────────

    /** @return Collection<int, Payment> */
    public function payments(): Collection
    {
        return Payment::query()->with(['reservation.customer', 'customer', 'refunds'])
            ->whereIn('status', [PaymentStatus::Succeeded, PaymentStatus::Pending])->latest('id')->limit(100)->get();
    }

    /**
     * Holds on cards now, the soonest to expire first.
     *
     * @return Collection<int, Deposit>
     */
    public function held(): Collection
    {
        return Deposit::query()->with('reservation.customer')->whereIn('status', DepositStatus::open())
            ->orderByRaw('expires_at is null, expires_at')->get();
    }

    /**
     * Today's pickups with no hold yet: staff press "Place deposit" at the counter.
     *
     * @return Collection<int, Reservation>
     */
    public function toPlace(): Collection
    {
        $end = LocalTime::now()->endOfDay()->utc();

        return Reservation::query()->with('customer')->where('status', ReservationStatus::Confirmed)
            ->where('pickup_at', '<=', $end)
            ->whereDoesntHave('deposits', fn ($q) => $q->whereIn('status', [...DepositStatus::open(), DepositStatus::Kept, DepositStatus::PartlyKept, DepositStatus::Released]))
            ->orderBy('pickup_at')->get();
    }

    /** @return Collection<int, Deposit> */
    public function settledDeposits(): Collection
    {
        return Deposit::query()->with(['reservation.customer', 'settler'])
            ->whereIn('status', [DepositStatus::Kept, DepositStatus::PartlyKept, DepositStatus::Released])->latest('settled_at')->limit(50)->get();
    }

    /** @return Collection<int, Refund> */
    public function refunds(): Collection
    {
        return Refund::query()->with(['reservation.customer', 'payment', 'creator'])->latest('id')->limit(100)->get();
    }

    /**
     * Paid, but the car could not be kept: money to send back.
     *
     * @return Builder<Payment>
     */
    public static function toSend(): Builder
    {
        return Payment::query()->where('needs_refund', true)->where('status', PaymentStatus::Succeeded);
    }

    /** @return Builder<Payment> */
    public static function failedPayments(): Builder
    {
        // Only failures that still matter: a booking checkout that was retried and paid is not listed.
        return Payment::query()->where('status', PaymentStatus::Failed)->whereNotNull('reservation_id');
    }

    /** @return Collection<int, Payment> */
    public function failed(): Collection
    {
        return self::failedPayments()->with('reservation.customer')->latest('id')->limit(100)->get();
    }

    /** @return Collection<int, Deposit> */
    public function failedDeposits(): Collection
    {
        return Deposit::query()->with('reservation.customer')->whereIn('status', [DepositStatus::Failed, DepositStatus::Expired])
            ->whereDoesntHave('reservation.deposits', fn ($q) => $q->whereIn('status', DepositStatus::open()))->latest('id')->limit(50)->get();
    }

    public function stripeKey(): ?string
    {
        return app(PaymentGateway::class)->publishableKey();
    }

    // ── Actions ─────────────────────────────────────────────────────────────

    public function placeDeposit(int $reservationId, Deposits $deposits): void
    {
        abort_unless($this->staff()->can('payments.view'), 403);
        $reservation = Reservation::query()->findOrFail($reservationId);

        try {
            $deposit = $deposits->place($reservation, $this->staff());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Deposit not placed')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }

        match ($deposit->status) {
            DepositStatus::Held => Notification::make()->success()->title('Deposit on hold · #'.$reservation->number)->body(Money::format($deposit->amount_cents).' on '.$this->cardLine($deposit).'.')->send(),
            DepositStatus::NeedsAction => Notification::make()->warning()->title('The bank wants the renter to confirm')->body('Hand the iPad to the renter and press "Confirm on this iPad".')->send(),
            default => Notification::make()->danger()->title('The card was declined')->body('Ask for another card. Code: '.$deposit->failure_code)->send(),
        };
    }

    public function refreshDeposit(int $depositId, Deposits $deposits): void
    {
        $deposit = $deposits->refresh(Deposit::query()->findOrFail($depositId));
        if ($deposit->status === DepositStatus::Held) {
            Notification::make()->success()->title('Deposit on hold · #'.$deposit->reservation->number)->send();
        }
    }

    public function openCapture(int $depositId): void
    {
        abort_unless($this->staff()->can('deposits.settle'), 403);
        $deposit = Deposit::query()->findOrFail($depositId);
        $this->resetErrorBag();
        $this->captureId = $deposit->id;
        $this->captureMode = 'part';
        $this->captureAmount = '';
        $this->captureReason = '';
        $this->dispatch('open-modal', id: 'capture-deposit');
    }

    public function capture(Deposits $deposits): void
    {
        abort_unless($this->staff()->can('deposits.settle'), 403);
        $this->resetErrorBag();
        $deposit = Deposit::query()->findOrFail($this->captureId);
        $cents = $this->captureMode === 'all' ? $deposit->amount_cents : Money::parse($this->captureAmount);
        if ($cents === null) {
            $this->addError('captureAmount', 'Enter an amount in dollars, like 45.00.');

            return;
        }

        try {
            $deposits->capture($deposit, $cents, $this->captureReason, $this->staff());
        } catch (ValidationException $e) {
            $map = ['amount' => 'captureAmount', 'reason' => 'captureReason'];
            foreach ($e->errors() as $key => $messages) {
                $this->addError($map[$key] ?? 'captureAmount', $messages[0]);
            }

            return;
        }

        $this->dispatch('close-modal', id: 'capture-deposit');
        Notification::make()->success()->title('Kept '.Money::format($cents).' · #'.$deposit->reservation->number)
            ->body($cents < $deposit->amount_cents ? 'The rest of the hold is released automatically.' : 'The whole hold was kept.')->send();
    }

    public function release(int $depositId, Deposits $deposits): void
    {
        abort_unless($this->staff()->can('deposits.release'), 403);
        $deposit = Deposit::query()->findOrFail($depositId);
        $deposits->release($deposit, $this->staff());
        Notification::make()->success()->title('Deposit released · #'.$deposit->reservation->number)->body(Money::format($deposit->amount_cents).' goes back to the card.')->send();
    }

    public function openRefund(int $paymentId, Refunds $refunds): void
    {
        abort_unless($this->staff()->can('refunds.create'), 403);
        $payment = Payment::query()->findOrFail($paymentId);
        $this->resetErrorBag();
        $this->refundId = $payment->id;
        $this->refundAmount = number_format($refunds->refundable($payment) / 100, 2, '.', '');
        $this->refundReason = $payment->needs_refund ? 'Paid after the hold ended and the car was taken' : '';
        $this->dispatch('open-modal', id: 'refund-payment');
    }

    public function refund(Refunds $refunds): void
    {
        abort_unless($this->staff()->can('refunds.create'), 403);
        $this->resetErrorBag();
        $payment = Payment::query()->findOrFail($this->refundId);
        $cents = Money::parse($this->refundAmount);
        if ($cents === null) {
            $this->addError('refundAmount', 'Enter an amount in dollars, like 45.00.');

            return;
        }

        try {
            $refund = $refunds->refund($payment, $cents, $this->refundReason, $this->staff());
        } catch (ValidationException $e) {
            $map = ['amount' => 'refundAmount', 'reason' => 'refundReason'];
            foreach ($e->errors() as $key => $messages) {
                $this->addError($map[$key] ?? 'refundAmount', $messages[0]);
            }

            return;
        }

        $this->dispatch('close-modal', id: 'refund-payment');
        Notification::make()->success()->title('Refund '.Money::format($cents).' · '.$refund->status->label())
            ->body('Banks take 5–10 business days to show it on the card.')->send();
    }

    public function captureDeposit(): ?Deposit
    {
        return $this->captureId === null ? null : Deposit::query()->with('reservation')->find($this->captureId);
    }

    public function refundPayment(): ?Payment
    {
        return $this->refundId === null ? null : Payment::query()->with('reservation')->find($this->refundId);
    }

    public function cardLine(Deposit|Payment $row): string
    {
        $card = $row->card();

        return $card === null ? ($row instanceof Payment && $row->method === 'cash' ? 'Cash' : '—') : ucfirst($card->brand).' •• '.$card->last4;
    }

    private function staff(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
