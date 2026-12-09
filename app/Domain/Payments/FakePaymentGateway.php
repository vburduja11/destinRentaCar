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

    /** @var array<string, PaymentIntentResult> keyed by intent id */
    private array $intents = [];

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

        return $this->created[$idempotencyKey] = $this->intents[$id] = new PaymentIntentResult(
            id: $id,
            amountCents: $amountCents,
            status: 'requires_payment_method',
            clientSecret: $id.'_secret_fake',
        );
    }

    public function retrievePaymentIntent(string $id): PaymentIntentResult
    {
        return $this->intents[$id] ?? throw new InvalidArgumentException("No such payment intent: {$id}");
    }

    public function webhookEvent(string $payload, string $signature): WebhookEvent
    {
        return WebhookEvent::verify($payload, $signature, (string) config('services.stripe.webhook_secret'));
    }

    /** Test helper: the customer pays with Stripe's test Visa 4242. */
    public function pay(string $id, string $brand = 'visa', string $last4 = '4242', string $funding = 'credit'): void
    {
        $intent = $this->retrievePaymentIntent($id);
        $this->intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'succeeded', $intent->clientSecret,
            card: new CardDetails($brand, $last4, 12, 2030, $funding), paymentMethodId: 'pm_fake_'.Str::lower(Str::random(14)));
    }

    /** Test helper: the customer's bank declines. */
    public function decline(string $id, string $code = 'card_declined'): void
    {
        $intent = $this->retrievePaymentIntent($id);
        $this->intents[$id] = new PaymentIntentResult($id, $intent->amountCents, 'requires_payment_method', $intent->clientSecret, declineCode: $code);
    }
}
