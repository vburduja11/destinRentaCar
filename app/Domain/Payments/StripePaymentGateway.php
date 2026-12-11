<?php

namespace App\Domain\Payments;

use Stripe\Charge;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Stripe\PaymentMethod;
use Stripe\Refund;
use Stripe\SetupIntent;
use Stripe\StripeClient;

/**
 * The real gateway (stripe-php), on the API version pinned in config/services.php.
 * Test keys until launch (Phase 14). Card data stays with Stripe.
 */
final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly ?string $publishableKey,
        private readonly string $webhookSecret,
        private readonly ?string $paymentMethodConfiguration = null,
        private readonly bool $extendedAuthorization = false,
    ) {}

    /** Every payment method type Stripe lets us exclude, except card (API 2026-11-18). */
    public const NOT_CARD = [
        'acss_debit', 'affirm', 'afterpay_clearpay', 'alipay', 'alma', 'amazon_pay', 'au_becs_debit', 'bacs_debit',
        'bancontact', 'billie', 'bizum', 'blik', 'boleto', 'cashapp', 'crypto', 'customer_balance', 'eps', 'fpx',
        'giropay', 'grabpay', 'ideal', 'kakao_pay', 'klarna', 'konbini', 'kr_card', 'mb_way', 'mobilepay',
        'multibanco', 'naver_pay', 'nz_bank_account', 'oxxo', 'pay_by_bank', 'payco', 'paynow', 'paypal', 'paypay',
        'payto', 'pix', 'promptpay', 'revolut_pay', 'samsung_pay', 'satispay', 'scalapay', 'sepa_debit', 'sequra',
        'sofort', 'sunbit', 'swish', 'twint', 'upi', 'us_bank_account', 'wechat_pay', 'wero', 'zip',
    ];

    public function publishableKey(): ?string
    {
        return $this->publishableKey ?: null;
    }

    public function createCustomer(string $name, string $email, ?string $phone, string $idempotencyKey): string
    {
        return $this->guard(fn () => $this->stripe->customers->create(
            array_filter(['name' => $name, 'email' => $email, 'phone' => $phone]),
            ['idempotency_key' => $idempotencyKey],
        )->id);
    }

    public function createPaymentIntent(
        int $amountCents,
        string $idempotencyKey,
        array $metadata = [],
        bool $manualCapture = false,
        ?string $customerId = null,
        bool $saveCard = false,
    ): PaymentIntentResult {
        $params = [
            'amount' => $amountCents,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true],
            'capture_method' => $manualCapture ? 'manual' : 'automatic',
            'metadata' => $metadata,
        ];
        // Card only: Apple Pay and Google Pay ride on card (spec §10). Best set once as a card-only
        // payment method configuration in the Stripe Dashboard (STRIPE_PAYMENT_METHOD_CONFIGURATION);
        // until then every other type is excluded here.
        if ($this->paymentMethodConfiguration !== null) {
            $params['payment_method_configuration'] = $this->paymentMethodConfiguration;
        } else {
            $params['excluded_payment_method_types'] = self::NOT_CARD;
        }
        if ($customerId !== null) {
            $params['customer'] = $customerId;
        }
        if ($saveCard) {
            $params['setup_future_usage'] = 'off_session';
        }
        if ($manualCapture && $this->extendedAuthorization) {
            $params['payment_method_options'] = ['card' => ['request_extended_authorization' => 'if_available']];
        }

        return $this->guard(fn () => $this->result($this->stripe->paymentIntents->create($params, ['idempotency_key' => $idempotencyKey])));
    }

    public function retrievePaymentIntent(string $id): PaymentIntentResult
    {
        return $this->guard(fn () => $this->result($this->stripe->paymentIntents->retrieve($id, ['expand' => ['payment_method', 'latest_charge']])));
    }

    public function placeHold(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = false): PaymentIntentResult
    {
        return $this->confirmOnSavedCard([
            'amount' => $amountCents,
            'capture_method' => 'manual',
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'metadata' => $metadata,
            'off_session' => $offSession,
        ] + ($this->extendedAuthorization ? ['payment_method_options' => ['card' => ['request_extended_authorization' => 'if_available']]] : []), $idempotencyKey);
    }

    public function capture(string $paymentIntentId, int $amountCents, string $idempotencyKey): PaymentIntentResult
    {
        $this->guard(fn () => $this->stripe->paymentIntents->capture($paymentIntentId, ['amount_to_capture' => $amountCents], ['idempotency_key' => $idempotencyKey]));

        return $this->retrievePaymentIntent($paymentIntentId);
    }

    public function cancel(string $paymentIntentId, string $idempotencyKey): PaymentIntentResult
    {
        $this->guard(fn () => $this->stripe->paymentIntents->cancel($paymentIntentId, [], ['idempotency_key' => $idempotencyKey]));

        return $this->retrievePaymentIntent($paymentIntentId);
    }

    public function chargeSavedCard(int $amountCents, string $customerId, string $paymentMethodId, string $idempotencyKey, array $metadata = [], bool $offSession = true): PaymentIntentResult
    {
        return $this->confirmOnSavedCard([
            'amount' => $amountCents,
            'capture_method' => 'automatic',
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'metadata' => $metadata,
            'off_session' => $offSession,
        ], $idempotencyKey);
    }

    public function refund(string $paymentIntentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundResult
    {
        return $this->guard(fn () => $this->refundResult($this->stripe->refunds->create(
            ['payment_intent' => $paymentIntentId, 'amount' => $amountCents, 'metadata' => $metadata],
            ['idempotency_key' => $idempotencyKey],
        )));
    }

    public function retrieveRefund(string $id): RefundResult
    {
        return $this->guard(fn () => $this->refundResult($this->stripe->refunds->retrieve($id)));
    }

    public function createSetupIntent(string $customerId, string $idempotencyKey, array $metadata = []): SetupIntentResult
    {
        $params = [
            'customer' => $customerId,
            'usage' => 'off_session',
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => $metadata,
        ];
        // Card only, as for payments (spec §10).
        if ($this->paymentMethodConfiguration !== null) {
            $params['payment_method_configuration'] = $this->paymentMethodConfiguration;
        } else {
            $params['excluded_payment_method_types'] = self::NOT_CARD;
        }

        return $this->guard(fn () => $this->setupResult($this->stripe->setupIntents->create($params, ['idempotency_key' => $idempotencyKey])));
    }

    public function retrieveSetupIntent(string $id): SetupIntentResult
    {
        return $this->guard(fn () => $this->setupResult($this->stripe->setupIntents->retrieve($id, ['expand' => ['payment_method']])));
    }

    private function setupResult(SetupIntent $intent): SetupIntentResult
    {
        $method = $intent->payment_method;
        $card = $method instanceof PaymentMethod && $method->card !== null
            ? new CardDetails((string) $method->card->brand, (string) $method->card->last4, (int) $method->card->exp_month, (int) $method->card->exp_year, $method->card->funding)
            : null;

        return new SetupIntentResult(
            id: $intent->id,
            status: (string) $intent->status,
            clientSecret: $intent->client_secret,
            paymentMethodId: $method instanceof PaymentMethod ? $method->id : (is_string($method) ? $method : null),
            card: $card,
            customerId: is_string($intent->customer) ? $intent->customer : ($intent->customer->id ?? null),
        );
    }

    public function listPaymentIntents(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->guard(function () use ($from, $to) {
            $list = [];
            $page = $this->stripe->paymentIntents->all(['created' => ['gte' => $from->getTimestamp(), 'lte' => $to->getTimestamp()], 'limit' => 100]);
            foreach ($page->autoPagingIterator() as $intent) {
                $list[] = $this->result($intent);
            }

            return $list;
        });
    }

    public function listRefunds(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->guard(function () use ($from, $to) {
            $list = [];
            $page = $this->stripe->refunds->all(['created' => ['gte' => $from->getTimestamp(), 'lte' => $to->getTimestamp()], 'limit' => 100]);
            foreach ($page->autoPagingIterator() as $refund) {
                $list[] = $this->refundResult($refund);
            }

            return $list;
        });
    }

    /**
     * Creates and confirms a card PaymentIntent on a saved card. A decline (or "authentication
     * required" off session) comes back as the intent Stripe left behind, with its decline code.
     *
     * @param  array<string, mixed>  $params
     */
    private function confirmOnSavedCard(array $params, string $idempotencyKey): PaymentIntentResult
    {
        // Card only, as at booking; no redirects, so no return URL is needed for a saved card.
        $params += ['currency' => 'usd', 'confirm' => true, 'automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never']];
        if ($this->paymentMethodConfiguration !== null) {
            $params['payment_method_configuration'] = $this->paymentMethodConfiguration;
        } else {
            $params['excluded_payment_method_types'] = self::NOT_CARD;
        }
        if (! $params['off_session']) {
            unset($params['off_session']);
        }

        try {
            $intent = $this->stripe->paymentIntents->create($params, ['idempotency_key' => $idempotencyKey]);
        } catch (ApiErrorException $e) {
            if (! $e instanceof CardException) {
                throw GatewayError::from($e, $e->getStripeCode());
            }
            $failed = $e->getError()?->payment_intent;
            if ($failed === null) {
                throw $e;
            }

            return new PaymentIntentResult(
                id: (string) $failed->id,
                amountCents: (int) $failed->amount,
                status: (string) $failed->status,
                clientSecret: $failed->client_secret,
                declineCode: $e->getDeclineCode() ?? $e->getStripeCode(),
                paymentMethodId: (string) $params['payment_method'],
            );
        }

        return $this->retrievePaymentIntent($intent->id);
    }

    /**
     * Stripe trouble (not a decline) becomes a GatewayError with a message people can act on.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function guard(callable $call): mixed
    {
        try {
            return $call();
        } catch (ApiErrorException $e) {
            throw GatewayError::from($e, $e->getStripeCode());
        }
    }

    /** Stripe TEST keys (sk_test_…): local demo data may use Stripe's test cards. */
    public function isTestMode(): bool
    {
        return str_starts_with((string) $this->stripe->getApiKey(), 'sk_test_');
    }

    /**
     * Local demo data only: pays an intent with Stripe's test Visa (pm_card_visa), as a renter would in
     * the Payment Element. Refuses live keys.
     */
    public function payWithTestCard(string $paymentIntentId): void
    {
        if (! $this->isTestMode()) {
            throw new \LogicException('Test cards only work with Stripe test keys.');
        }
        $this->guard(fn () => $this->stripe->paymentIntents->confirm($paymentIntentId, ['payment_method' => 'pm_card_visa', 'return_url' => url('/')]));
    }

    private function refundResult(Refund $refund): RefundResult
    {
        return new RefundResult((string) $refund->id, (int) $refund->amount, (string) $refund->status, $refund->failure_reason ?? null);
    }

    public function webhookEvent(string $payload, string $signature): WebhookEvent
    {
        return WebhookEvent::verify($payload, $signature, $this->webhookSecret);
    }

    private function result(PaymentIntent $intent): PaymentIntentResult
    {
        $method = $intent->payment_method;
        $error = $intent->last_payment_error;
        $card = null;
        if ($method instanceof PaymentMethod && $method->card !== null) {
            $card = new CardDetails(
                (string) $method->card->brand,
                (string) $method->card->last4,
                (int) $method->card->exp_month,
                (int) $method->card->exp_year,
                $method->card->funding,
                $method->billing_details->name ?? null,
            );
        }

        $charge = $intent->latest_charge;
        $captureBefore = null;
        if ($charge instanceof Charge && isset($charge->payment_method_details->card->capture_before)) {
            $captureBefore = (new \DateTimeImmutable)->setTimestamp((int) $charge->payment_method_details->card->capture_before);
        }

        return new PaymentIntentResult(
            id: $intent->id,
            amountCents: (int) $intent->amount,
            status: (string) $intent->status,
            clientSecret: $intent->client_secret,
            declineCode: $error === null ? null : ($error->decline_code ?? $error->code ?? null),
            card: $card,
            paymentMethodId: $method instanceof PaymentMethod ? $method->id : (is_string($method) ? $method : null),
            captureBefore: $captureBefore,
            amountReceivedCents: (int) $intent->amount_received,
        );
    }
}
