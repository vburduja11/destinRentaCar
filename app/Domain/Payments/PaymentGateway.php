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

    /**
     * A deposit hold on a saved card: manual capture, extended authorization if available.
     * Off session when the renter is not there (scheduled holds); otherwise 3-D Secure may be asked on the iPad.
     * A decline comes back as a result with a decline code, never as an exception.
     *
     * @param  array<string, string>  $metadata
     */
    public function placeHold(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = false): PaymentIntentResult;

    /** Keeps part or all of a hold; Stripe releases the rest. */
    public function capture(string $paymentIntentId, int $amountCents, string $idempotencyKey): PaymentIntentResult;

    /** Releases a hold in full. */
    public function cancel(string $paymentIntentId, string $idempotencyKey): PaymentIntentResult;

    /**
     * Charges the saved card: off session with nobody present (return charges above the hold), or
     * on session from Manage My Booking, where 3-D Secure can come back as requires_action.
     *
     * @param  array<string, string>  $metadata
     */
    public function chargeSavedCard(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = true): PaymentIntentResult;

    /** @param array<string, string> $metadata */
    public function refund(string $paymentIntentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundResult;

    public function retrieveRefund(string $id): RefundResult;

    /**
     * Saves a card for later without charging it (card only), e.g. a different card for the deposit hold.
     *
     * @param  array<string, string>  $metadata
     */
    public function createSetupIntent(string $customerId, string $idempotencyKey, array $metadata = []): SetupIntentResult;

    public function retrieveSetupIntent(string $id): SetupIntentResult;

    /** @return list<PaymentIntentResult> PaymentIntents created from $from to $to, both included (nightly reconcile). */
    public function listPaymentIntents(\DateTimeInterface $from, \DateTimeInterface $to): array;

    /** @return list<RefundResult> Refunds created from $from to $to, both included (nightly reconcile). */
    public function listRefunds(\DateTimeInterface $from, \DateTimeInterface $to): array;

    /** @throws InvalidWebhook */
    public function webhookEvent(string $payload, string $signature): WebhookEvent;
}
