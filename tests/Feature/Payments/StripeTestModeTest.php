<?php

use App\Domain\Payments\StripePaymentGateway;
use App\Domain\Payments\WebhookEvent;
use Stripe\Exception\CardException;
use Stripe\StripeClient;

/*
 * Against the real Stripe API in test mode. Opt-in (`make test-stripe`), never with a live key.
 * Reads the test key from .env; the key is never printed.
 */

beforeEach(function () {
    if (getenv('STRIPE_TEST_MODE') !== '1') {
        $this->markTestSkipped('Run with make test-stripe.');
    }
    $env = Dotenv\Dotenv::parse((string) file_get_contents(base_path('.env')));
    $this->secret = (string) ($env['STRIPE_SECRET'] ?? '');
    if (! str_starts_with($this->secret, 'sk_test_')) {
        $this->markTestSkipped('Needs a Stripe test secret key (sk_test_…) in .env.');
    }
    $this->client = new StripeClient(['api_key' => $this->secret, 'stripe_version' => config('services.stripe.api_version')]);
    $this->gateway = new StripePaymentGateway($this->client, $env['STRIPE_KEY'] ?? null, 'whsec_unused');
})->group('stripe');

it('creates a customer and a card-saving intent, honouring the idempotency key', function () {
    $run = bin2hex(random_bytes(6));
    $customer = $this->gateway->createCustomer('Jordan A. Reyes', 'jordan.reyes@example.com', null, "test:{$run}:customer");
    $again = $this->gateway->createCustomer('Jordan A. Reyes', 'jordan.reyes@example.com', null, "test:{$run}:customer");

    $a = $this->gateway->createPaymentIntent(28703, "test:{$run}:booking", ['booking_number' => 'DRC-TEST', 'purpose' => 'booking', 'environment' => 'testing'], customerId: $customer, saveCard: true);
    $b = $this->gateway->createPaymentIntent(28703, "test:{$run}:booking", ['booking_number' => 'DRC-TEST', 'purpose' => 'booking', 'environment' => 'testing'], customerId: $customer, saveCard: true);

    expect($customer)->toStartWith('cus_')->toBe($again)
        ->and($a->id)->toBe($b->id)
        ->and($a->status)->toBe('requires_payment_method')
        ->and($a->clientSecret)->toStartWith($a->id.'_secret_');

    $raw = $this->client->paymentIntents->retrieve($a->id);
    expect($raw->setup_future_usage)->toBe('off_session')
        ->and($raw->currency)->toBe('usd')
        // Card only; Link cannot be excluded server-side and is hidden in the Payment Element (wallets.link = never).
        ->and(array_values(array_diff($raw->payment_method_types, ['link'])))->toBe(['card'])
        ->and($raw->metadata['booking_number'])->toBe('DRC-TEST');
})->group('stripe');

it('reads back brand, last 4, expiry and funding after a test card pays', function () {
    $run = bin2hex(random_bytes(6));
    $intent = $this->gateway->createPaymentIntent(1500, "test:{$run}:paid", ['purpose' => 'booking']);
    // Test tooling only: play the customer's browser with Stripe's test Visa.
    $this->client->paymentIntents->confirm($intent->id, ['payment_method' => 'pm_card_visa', 'return_url' => 'https://example.com/return']);

    $paid = $this->gateway->retrievePaymentIntent($intent->id);

    expect($paid->status)->toBe('succeeded')
        ->and($paid->card?->brand)->toBe('visa')
        ->and($paid->card?->last4)->toBe('4242')
        ->and($paid->card?->funding)->toBe('credit')
        ->and($paid->card?->expYear)->toBeGreaterThan(2026);
})->group('stripe');

it('reports a declined test card', function () {
    $run = bin2hex(random_bytes(6));
    $intent = $this->gateway->createPaymentIntent(1500, "test:{$run}:declined", ['purpose' => 'booking']);
    try {
        $this->client->paymentIntents->confirm($intent->id, ['payment_method' => 'pm_card_chargeDeclined', 'return_url' => 'https://example.com/return']);
    } catch (CardException) {
    }

    expect($this->gateway->retrievePaymentIntent($intent->id))
        ->status->toBe('requires_payment_method')
        ->declineCode->toBe('generic_decline');
})->group('stripe');

it('verifies webhook signatures the way Stripe signs them', function () {
    $payload = json_encode(['id' => 'evt_test', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_x']]]);

    expect(WebhookEvent::verify($payload, stripeSignature($payload, 'whsec_x'), 'whsec_x')->objectId)->toBe('pi_x');
})->group('stripe');

it('lists the payment intents and refunds of a time window for the nightly reconcile', function () {
    $run = bin2hex(random_bytes(6));
    $intent = $this->gateway->createPaymentIntent(1700, "test:{$run}:reconcile", ['purpose' => 'booking']);
    $this->client->paymentIntents->confirm($intent->id, ['payment_method' => 'pm_card_visa', 'return_url' => 'https://example.com/return']);
    $refund = $this->gateway->refund($intent->id, 700, "test:{$run}:reconcile:refund");
    $from = now()->subMinutes(5)->toDateTimeImmutable();
    $to = now()->addMinute()->toDateTimeImmutable();

    $listed = collect($this->gateway->listPaymentIntents($from, $to))->keyBy('id');
    expect($listed->has($intent->id))->toBeTrue()
        ->and($listed[$intent->id]->status)->toBe('succeeded')
        ->and($listed[$intent->id]->amountReceivedCents)->toBe(1700)
        ->and(collect($this->gateway->listRefunds($from, $to))->pluck('id'))->toContain($refund->id);
})->group('stripe');

it('saves a card-only deposit card with a SetupIntent and reads the card summary back', function () {
    $run = bin2hex(random_bytes(6));
    $customer = $this->gateway->createCustomer('Jordan A. Reyes', 'jordan.reyes@example.com', null, "test:{$run}:customer");
    $setup = $this->gateway->createSetupIntent($customer, "test:{$run}:deposit-card", ['booking' => 'DRC-TEST', 'purpose' => 'deposit_card', 'environment' => 'testing']);
    $again = $this->gateway->createSetupIntent($customer, "test:{$run}:deposit-card", ['booking' => 'DRC-TEST', 'purpose' => 'deposit_card', 'environment' => 'testing']);

    $raw = $this->client->setupIntents->retrieve($setup->id);
    expect($setup->id)->toStartWith('seti_')->toBe($again->id)
        ->and($setup->clientSecret)->toStartWith($setup->id.'_secret_')
        ->and($raw->usage)->toBe('off_session')
        ->and(array_values(array_diff($raw->payment_method_types, ['link'])))->toBe(['card']);

    // Test tooling only: play the renter's browser with Stripe's test Mastercard.
    $this->client->setupIntents->confirm($setup->id, ['payment_method' => 'pm_card_mastercard', 'return_url' => 'https://example.com/return']);
    $saved = $this->gateway->retrieveSetupIntent($setup->id);

    expect($saved->succeeded())->toBeTrue()
        ->and($saved->paymentMethodId)->toStartWith('pm_')
        ->and($saved->card?->brand)->toBe('mastercard')
        ->and($saved->card?->last4)->toBe('4444')
        ->and($saved->customerId)->toBe($customer);
})->group('stripe');
