<?php

namespace App\Domain\Payments;

/**
 * Our own boundary around Stripe. The website, admin and jobs only ever talk
 * to this interface: StripePaymentGateway in real use, FakePaymentGateway in tests.
 *
 * Money is always integer cents. Every create call carries an idempotency key
 * such as "res:DRC-10458:booking:1".
 */
interface PaymentGateway
{
    /** The publishable key for Stripe.js, or null when payments are not set up. */
    public function publishableKey(): ?string;

    /** @return string the Stripe customer id */
    public function createCustomer(string $name, string $email, ?string $phone, string $idempotencyKey): string;

    /**
     * @param  array<string, string>  $metadata  booking number, purpose, environment
     * @param  bool  $saveCard  setup_future_usage=off_session, for the deposit and after-return charges
     */
    public function createPaymentIntent(
        int $amountCents,
        string $idempotencyKey,
        array $metadata = [],
        bool $manualCapture = false,
        ?string $customerId = null,
        bool $saveCard = false,
    ): PaymentIntentResult;

    /** The intent as Stripe has it now, with the card's brand, last 4, expiry and funding once paid. */
    public function retrievePaymentIntent(string $id): PaymentIntentResult;

    /** @throws InvalidWebhook */
    public function webhookEvent(string $payload, string $signature): WebhookEvent;
}
