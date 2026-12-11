<?php

namespace App\Domain\Payments;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * In-memory gateway for tests and local work without Stripe keys. Behaves like Stripe where it
 * matters: idempotency keys, a new intent waits for the customer, and webhooks are signed.
 */
final class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string, PaymentIntentResult> keyed by idempotency key */
    public array $created = [];

    /** @var array<string, array<string, mixed>> what each create call asked for, keyed by idempotency key */
    public array $requests = [];

    /** @var array<string, string> idempotency key => customer id */
    public array $customers = [];

    /**
     * Keyed by intent id. Shared by every fake in the process, like Stripe's own records: the browser-test
     * server builds a new gateway per request, and must still find a hold the test placed. Ids are random.
     *
     * @var array<string, PaymentIntentResult>
     */
    private static array $intents = [];

    /** What the next hold does: held, declined (card_declined) or requires_action (3-D Secure). */
    public string $nextHold = 'held';

    /** What the next saved-card charge does: succeeded or declined. */
    public string $nextCharge = 'succeeded';

    /** Test knob: the next capture, cancel or refund fails at Stripe (an outage, an unknown payment). */
    public ?string $failNext = null;

    /** @var array<string, int> intent id => amount kept */
    public array $captures = [];

    /** @var list<string> intent ids released */
    public array $canceled = [];

    /** @var array<string, RefundResult> keyed by refund id */
    public array $refunds = [];

    /** @var array<string, RefundResult> keyed by idempotency key */
    private array $refundKeys = [];

    /** @var array<string, array{customer: string, metadata: array<string, string>}> SetupIntent requests by idempotency key */
    public array $setupRequests = [];

    /** @var array<string, SetupIntentResult> */
    public array $setupIntents = [];

    /** @var array<string, string> setup intent id => idempotency key */
    private array $setupKeys = [];

    /** @var array<string, int> intent or refund id => when this fake created it (unix time), for the list calls */
    private array $createdAt = [];

    public function publishableKey(): ?string
    {
        return config('services.stripe.key') ?: null;
    }

    public function createCustomer(string $name, string $email, ?string $phone, string $idempotencyKey): string
    {
        return $this->customers[$idempotencyKey] ??= 'cus_fake_'.Str::lower(Str::random(14));
    }

    public function createPaymentIntent(
        int $amountCents,
        string $idempotencyKey,
        array $metadata = [],
        bool $manualCapture = false,
        ?string $customerId = null,
        bool $saveCard = false,
    ): PaymentIntentResult {
        if (isset($this->created[$idempotencyKey])) {
            return $this->created[$idempotencyKey];
        }

        $this->requests[$idempotencyKey] = ['amount' => $amountCents, 'metadata' => $metadata, 'manual_capture' => $manualCapture, 'customer' => $customerId, 'save_card' => $saveCard];
        $id = 'pi_fake_'.Str::lower(Str::random(16));
        $this->createdAt[$id] = now()->getTimestamp();

        return $this->created[$idempotencyKey] = self::$intents[$id] = new PaymentIntentResult(
            id: $id,
            amountCents: $amountCents,
            status: 'requires_payment_method',
            clientSecret: $id.'_secret_fake',
        );
    }

    public function retrievePaymentIntent(string $id): PaymentIntentResult
    {
        return self::$intents[$id] ?? throw new InvalidArgumentException("No such payment intent: {$id}");
    }

    public function placeHold(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = false): PaymentIntentResult
    {
        if (isset($this->created[$idempotencyKey])) {
            return $this->created[$idempotencyKey];
        }
        $this->requests[$idempotencyKey] = ['amount' => $amountCents, 'metadata' => $metadata, 'manual_capture' => true, 'customer' => $customerId, 'payment_method' => $paymentMethodId, 'off_session' => $offSession];
        $id = 'pi_fake_'.Str::lower(Str::random(16));
        $this->createdAt[$id] = now()->getTimestamp();
        $card = new CardDetails('visa', '4242', 12, 2030, 'credit');

        return $this->created[$idempotencyKey] = self::$intents[$id] = match ($this->nextHold) {
            'declined' => new PaymentIntentResult($id, $amountCents, 'requires_payment_method', $id.'_secret_fake', declineCode: 'card_declined', paymentMethodId: $paymentMethodId),
            'requires_action' => new PaymentIntentResult($id, $amountCents, 'requires_action', $id.'_secret_fake', card: $card, paymentMethodId: $paymentMethodId),
            default => new PaymentIntentResult($id, $amountCents, 'requires_capture', $id.'_secret_fake', card: $card, paymentMethodId: $paymentMethodId, captureBefore: now()->addDays(7)->toDateTimeImmutable()),
        };
    }

    public function capture(string $paymentIntentId, int $amountCents, string $idempotencyKey): PaymentIntentResult
    {
        if ($this->failNext !== null) {
            $code = $this->failNext;
            $this->failNext = null;
            throw GatewayError::from(new \RuntimeException('fake: '.$code), $code);
        }
        $intent = $this->retrievePaymentIntent($paymentIntentId);
        if (isset($this->captures[$paymentIntentId])) {
            return $intent;
        }
        if (! $intent->isHeld() || $amountCents > $intent->amountCents) {
            throw new InvalidArgumentException("Cannot capture {$amountCents} from {$paymentIntentId} ({$intent->status}).");
        }
        $this->captures[$paymentIntentId] = $amountCents;

        return self::$intents[$paymentIntentId] = new PaymentIntentResult($paymentIntentId, $intent->amountCents, 'succeeded', null,
            card: $intent->card, paymentMethodId: $intent->paymentMethodId, amountReceivedCents: $amountCents);
    }

    public function cancel(string $paymentIntentId, string $idempotencyKey): PaymentIntentResult
    {
        if ($this->failNext !== null) {
            $code = $this->failNext;
            $this->failNext = null;
            throw GatewayError::from(new \RuntimeException('fake: '.$code), $code);
        }
        $intent = $this->retrievePaymentIntent($paymentIntentId);
        if ($intent->status !== 'canceled') {
            $this->canceled[] = $paymentIntentId;
        }

        return self::$intents[$paymentIntentId] = new PaymentIntentResult($paymentIntentId, $intent->amountCents, 'canceled', null, card: $intent->card, paymentMethodId: $intent->paymentMethodId);
    }

    public function chargeSavedCard(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = true): PaymentIntentResult
    {
        if (isset($this->created[$idempotencyKey])) {
            return $this->created[$idempotencyKey];
        }
        $this->requests[$idempotencyKey] = ['amount' => $amountCents, 'metadata' => $metadata, 'customer' => $customerId, 'payment_method' => $paymentMethodId, 'off_session' => $offSession];
        $id = 'pi_fake_'.Str::lower(Str::random(16));
        $this->createdAt[$id] = now()->getTimestamp();
        $card = new CardDetails('visa', '4242', 12, 2030, 'credit');

        return $this->created[$idempotencyKey] = self::$intents[$id] = match ($this->nextCharge) {
            'declined' => new PaymentIntentResult($id, $amountCents, 'requires_payment_method', null, declineCode: 'card_declined', paymentMethodId: $paymentMethodId),
            'requires_action' => new PaymentIntentResult($id, $amountCents, 'requires_action', $id.'_secret_fake', card: $card, paymentMethodId: $paymentMethodId),
            default => new PaymentIntentResult($id, $amountCents, 'succeeded', null, card: $card, paymentMethodId: $paymentMethodId, amountReceivedCents: $amountCents),
        };
    }

    public function refund(string $paymentIntentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundResult
    {
        if ($this->failNext !== null) {
            $code = $this->failNext;
            $this->failNext = null;
            throw GatewayError::from(new \RuntimeException('fake: '.$code), $code);
        }
        if (isset($this->refundKeys[$idempotencyKey])) {
            return $this->refundKeys[$idempotencyKey];
        }
        $id = 're_fake_'.Str::lower(Str::random(16));
        $this->createdAt[$id] = now()->getTimestamp();
        $this->requests[$idempotencyKey] = ['amount' => $amountCents, 'payment_intent' => $paymentIntentId, 'metadata' => $metadata];

        return $this->refundKeys[$idempotencyKey] = $this->refunds[$id] = new RefundResult($id, $amountCents, 'succeeded');
    }

    public function retrieveRefund(string $id): RefundResult
    {
        return $this->refunds[$id] ?? throw new InvalidArgumentException("No such refund: {$id}");
    }

    public function createSetupIntent(string $customerId, string $idempotencyKey, array $metadata = []): SetupIntentResult
    {
        foreach ($this->setupIntents as $intent) {
            if (($this->setupKeys[$intent->id] ?? null) === $idempotencyKey) {
                return $intent;
            }
        }
        $this->setupRequests[$idempotencyKey] = ['customer' => $customerId, 'metadata' => $metadata];
        $id = 'seti_fake_'.Str::lower(Str::random(16));
        $this->setupKeys[$id] = $idempotencyKey;

        return $this->setupIntents[$id] = new SetupIntentResult($id, 'requires_payment_method', $id.'_secret_fake', customerId: $customerId);
    }

    public function retrieveSetupIntent(string $id): SetupIntentResult
    {
        return $this->setupIntents[$id] ?? throw new InvalidArgumentException("No such setup intent: {$id}");
    }

    /** Test helper: the renter enters a card in the Payment Element and Stripe saves it. */
    public function completeSetup(string $id, string $brand = 'visa', string $last4 = '4242', string $funding = 'credit'): void
    {
        $intent = $this->retrieveSetupIntent($id);
        $this->setupIntents[$id] = new SetupIntentResult($id, 'succeeded', $intent->clientSecret,
            'pm_fake_'.Str::lower(Str::random(14)), new CardDetails($brand, $last4, 12, 2030, $funding), $intent->customerId);
    }

    /** Only what this fake created (Stripe lists one account; the static intents are shared by every fake). */
    public function listPaymentIntents(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return array_values(array_map(fn (string $id) => self::$intents[$id], array_filter(
            array_keys($this->createdAt),
            fn (string $id) => isset(self::$intents[$id]) && $this->createdAt[$id] >= $from->getTimestamp() && $this->createdAt[$id] <= $to->getTimestamp(),
        )));
    }

    public function listRefunds(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return array_values(array_filter($this->refunds,
            fn (RefundResult $r) => ($this->createdAt[$r->id] ?? 0) >= $from->getTimestamp() && ($this->createdAt[$r->id] ?? 0) <= $to->getTimestamp()));
    }

    /** Test helper: count an intent made outside this fake (seedHold) as created now, for the list calls. */
    public function track(string $id): void
    {
        $this->createdAt[$id] = now()->getTimestamp();
    }

    /** Test helper: the renter finishes 3-D Secure on the iPad. */
    public function authenticate(string $id): void
    {
        $intent = $this->retrievePaymentIntent($id);
        self::$intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'requires_capture', $intent->clientSecret,
            card: $intent->card, paymentMethodId: $intent->paymentMethodId, captureBefore: now()->addDays(7)->toDateTimeImmutable());
    }

    /** Test helper: a refund's later state, as Stripe would report it in refund.updated. */
    public function settleRefund(string $id, string $status, ?string $reason = null): void
    {
        $r = $this->retrieveRefund($id);
        $this->refunds[$id] = new RefundResult($id, $r->amountCents, $status, $reason);
    }

    /** Test helper: a hold placed outside our records (e.g. seeded data) for capture or release. */
    public function seedHold(string $id, int $amountCents): void
    {
        self::$intents[$id] = new PaymentIntentResult($id, $amountCents, 'requires_capture', null, card: new CardDetails('visa', '4242', 12, 2030, 'credit'), captureBefore: now()->addDays(7)->toDateTimeImmutable());
    }

    public function webhookEvent(string $payload, string $signature): WebhookEvent
    {
        return WebhookEvent::verify($payload, $signature, (string) config('services.stripe.webhook_secret'));
    }

    /** Test helper: the customer pays with Stripe's test Visa 4242. */
    public function pay(string $id, string $brand = 'visa', string $last4 = '4242', string $funding = 'credit', ?string $holder = null): void
    {
        $intent = $this->retrievePaymentIntent($id);
        self::$intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'succeeded', $intent->clientSecret,
            card: new CardDetails($brand, $last4, 12, 2030, $funding, $holder), paymentMethodId: 'pm_fake_'.Str::lower(Str::random(14)));
    }

    /** Test helper: the renter finishes 3-D Secure for a saved-card charge and it goes through. */
    public function confirmCharge(string $id): void
    {
        $intent = $this->retrievePaymentIntent($id);
        self::$intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'succeeded', null, card: $intent->card, paymentMethodId: $intent->paymentMethodId, amountReceivedCents: $intent->amountCents);
    }

    /** Test helper: the customer's bank declines. */
    public function decline(string $id, string $code = 'card_declined'): void
    {
        $intent = $this->retrievePaymentIntent($id);
        self::$intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'requires_payment_method', $intent->clientSecret, declineCode: $code);
    }
}
