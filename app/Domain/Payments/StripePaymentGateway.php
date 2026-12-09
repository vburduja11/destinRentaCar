<?php

namespace App\Domain\Payments;

use Stripe\PaymentIntent;
use Stripe\PaymentMethod;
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
        return $this->stripe->customers->create(
            array_filter(['name' => $name, 'email' => $email, 'phone' => $phone]),
            ['idempotency_key' => $idempotencyKey],
        )->id;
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
        if ($manualCapture) {
            $params['payment_method_options'] = ['card' => ['request_extended_authorization' => 'if_available']];
        }

        return $this->result($this->stripe->paymentIntents->create($params, ['idempotency_key' => $idempotencyKey]));
    }

    public function retrievePaymentIntent(string $id): PaymentIntentResult
    {
        return $this->result($this->stripe->paymentIntents->retrieve($id, ['expand' => ['payment_method']]));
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
            );
        }

        return new PaymentIntentResult(
            id: $intent->id,
            amountCents: (int) $intent->amount,
            status: (string) $intent->status,
            clientSecret: $intent->client_secret,
            declineCode: $error === null ? null : ($error->decline_code ?? $error->code ?? null),
            card: $card,
            paymentMethodId: $method instanceof PaymentMethod ? $method->id : (is_string($method) ? $method : null),
        );
    }
}
