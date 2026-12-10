<?php

namespace App\Domain\Payments;

use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Emails\EmailMessage;
use App\Domain\Emails\Emails;
use App\Mail\StaffReport;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Nightly reconcile (spec §10, QA BUG-05): the last 36 hours of Stripe PaymentIntents and Refunds against
 * our payments, deposit holds and refunds, both ways. Read-only: it reports, staff decide. Each difference
 * goes to the activity log ("stripe-reconcile"); owners and managers get one email when there are any.
 */
final class StripeReconcile
{
    public const HOURS = 36;

    public function __construct(private readonly PaymentGateway $gateway, private readonly Emails $emails) {}

    /** @return list<string> the differences, one sentence each */
    public function run(): array
    {
        $to = CarbonImmutable::now();
        $from = $to->subHours(self::HOURS);
        $differences = [];

        $seen = [];
        foreach ($this->gateway->listPaymentIntents($from, $to) as $intent) {
            $seen[$intent->id] = true;
            array_push($differences, ...$this->checkIntent($intent));
        }
        // Ours → Stripe: anything we recorded in the window that Stripe did not list (made earlier, or never).
        $ours = Payment::query()->where('status', PaymentStatus::Succeeded)->whereNotNull('stripe_payment_intent_id')->whereBetween('paid_at', [$from, $to])->pluck('stripe_payment_intent_id')
            ->merge(Deposit::query()->whereNotNull('stripe_payment_intent_id')->whereBetween('updated_at', [$from, $to])->pluck('stripe_payment_intent_id'));
        foreach ($ours->unique() as $id) {
            if (! isset($seen[$id])) {
                array_push($differences, ...$this->checkIntent($this->gateway->retrievePaymentIntent((string) $id)));
            }
        }

        $seenRefunds = [];
        foreach ($this->gateway->listRefunds($from, $to) as $refund) {
            $seenRefunds[$refund->id] = true;
            array_push($differences, ...$this->checkRefund($refund));
        }
        foreach (Refund::query()->whereNotNull('stripe_refund_id')->whereBetween('created_at', [$from, $to])->pluck('stripe_refund_id') as $id) {
            if (! isset($seenRefunds[$id])) {
                array_push($differences, ...$this->checkRefund($this->gateway->retrieveRefund((string) $id)));
            }
        }

        $this->report($differences, $from, $to);

        return $differences;
    }

    /** @return list<string> */
    private function checkIntent(PaymentIntentResult $intent): array
    {
        $received = $intent->succeeded() ? ($intent->amountReceivedCents ?: $intent->amountCents) : 0;

        $payment = Payment::query()->with('reservation')->firstWhere('stripe_payment_intent_id', $intent->id);
        if ($payment !== null) {
            $where = $intent->id.' · '.($payment->reservation->number ?? 'no booking');
            $ours = $payment->status;
            if ($intent->succeeded() !== ($ours === PaymentStatus::Succeeded)) {
                return [$intent->succeeded()
                    ? "{$where}: Stripe says succeeded ".Money::format($received).", the admin says {$ours->value}."
                    : "{$where}: Stripe says {$intent->status}, the admin says {$ours->value}."];
            }
            if ($intent->succeeded() && $received !== (int) $payment->amount_cents) {
                return ["{$where}: Stripe took ".Money::format($received).', the admin recorded '.Money::format((int) $payment->amount_cents).'.'];
            }

            return [];
        }

        $deposit = Deposit::query()->with('reservation')->firstWhere('stripe_payment_intent_id', $intent->id);
        if ($deposit !== null) {
            $where = $intent->id.' · '.($deposit->reservation->number ?? 'no booking');
            $ours = $deposit->status;
            $heldAtStripe = $intent->isHeld();
            $heldHere = in_array($ours, [DepositStatus::Held, DepositStatus::NeedsAction], true);
            if ($heldAtStripe && ! $heldHere) {
                return ["{$where}: the deposit hold is still on the card at Stripe, the admin says {$ours->value}."];
            }
            if ($ours === DepositStatus::Held && ! $heldAtStripe) {
                return ["{$where}: the admin shows the deposit as held, Stripe says {$intent->status}."];
            }
            $kept = in_array($ours, [DepositStatus::Kept, DepositStatus::PartlyKept], true);
            if ($intent->succeeded() && (! $kept || $received !== (int) $deposit->kept_cents)) {
                return ["{$where}: Stripe kept ".Money::format($received).' of the deposit, the admin says '.$ours->value.' '.Money::format((int) $deposit->kept_cents).'.'];
            }

            return [];
        }

        // An abandoned checkout leaves an unpaid intent behind: only money that moved needs a record.
        if ($intent->succeeded() || $intent->isHeld()) {
            $what = $intent->isHeld() ? 'a hold' : 'a succeeded payment';

            return ["{$intent->id}: Stripe has {$what} of ".Money::format($intent->isHeld() ? $intent->amountCents : $received).' that is not in the admin.'];
        }

        return [];
    }

    /** @return list<string> */
    private function checkRefund(RefundResult $refund): array
    {
        $ours = Refund::query()->with('reservation')->firstWhere('stripe_refund_id', $refund->id);
        if ($ours === null) {
            return ["{$refund->id}: Stripe has a refund of ".Money::format($refund->amountCents).' that is not in the admin.'];
        }
        $where = $refund->id.' · '.($ours->reservation->number ?? 'no booking');
        if (RefundStatus::fromStripe($refund->status) !== $ours->status) {
            return ["{$where}: Stripe says the refund of ".Money::format($refund->amountCents)." is {$refund->status}, the admin says {$ours->status->value}."];
        }
        if ($refund->amountCents !== (int) $ours->amount_cents) {
            return ["{$where}: Stripe refunded ".Money::format($refund->amountCents).', the admin recorded '.Money::format((int) $ours->amount_cents).'.'];
        }

        return [];
    }

    /** @param list<string> $differences */
    private function report(array $differences, CarbonImmutable $from, CarbonImmutable $to): void
    {
        foreach ($differences as $line) {
            activity('stripe-reconcile')->withProperties(['from' => $from->toIso8601String(), 'to' => $to->toIso8601String()])->log($line);
        }
        $count = count($differences);
        $summary = $count === 0 ? 'Stripe reconcile: no differences' : 'Stripe reconcile: '.$count.' '.str('difference')->plural($count);
        activity('stripe-reconcile')->withProperties(['from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'differences' => $count])->log($summary);

        if ($count === 0) {
            return;
        }
        $message = new EmailMessage(
            subject: $summary,
            eyebrow: 'Nightly check',
            heading: 'Stripe and the admin do not match',
            intro: 'We compared Stripe with the admin for '.LocalTime::format($from, 'M j, g:i A').' to '.LocalTime::format($to, 'M j, g:i A').'. Check each line in the Stripe dashboard and the booking before changing anything.',
            rows: array_map(fn (string $line, int $i) => ['#'.($i + 1), $line], $differences, array_keys($differences)),
            buttonLabel: 'Open Payments & deposits',
            buttonUrl: url('/admin/payments'),
            note: 'Also saved in the activity log under "stripe-reconcile".',
            pill: 'Action needed',
            tone: 'warn',
        );
        foreach ($this->emails->staff() as $to) {
            Mail::to($to)->send(new StaffReport($message));
        }
    }
}
