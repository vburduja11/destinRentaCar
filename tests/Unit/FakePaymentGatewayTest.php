<?php

use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentIntentResult;

it('creates a payment intent in integer cents that waits for the customer, like Stripe', function () {
    $gateway = new FakePaymentGateway;

    $result = $gateway->createPaymentIntent(
        amountCents: 38700,
        idempotencyKey: 'res:DRC-10458:booking:1',
        metadata: ['booking_number' => 'DRC-10458', 'purpose' => 'booking'],
        customerId: 'cus_fake_1',
        saveCard: true,
    );

    expect($result)->toBeInstanceOf(PaymentIntentResult::class)
        ->and($result->id)->toStartWith('pi_fake_')
        ->and($result->amountCents)->toBe(38700)
        ->and($result->status)->toBe('requires_payment_method')
        ->and($result->clientSecret)->not->toBeNull()
        ->and($gateway->requests['res:DRC-10458:booking:1'])->toMatchArray(['customer' => 'cus_fake_1', 'save_card' => true, 'manual_capture' => false]);
});

it('returns the same intent for a repeated idempotency key', function () {
    $gateway = new FakePaymentGateway;

    $a = $gateway->createPaymentIntent(38700, 'res:DRC-10458:booking:1');
    $b = $gateway->createPaymentIntent(38700, 'res:DRC-10458:booking:1');

    expect($a->id)->toBe($b->id)->and($gateway->created)->toHaveCount(1);
});

it('lets a test play the customer paying, keeping only brand, last 4, expiry and funding', function () {
    $gateway = new FakePaymentGateway;
    $intent = $gateway->createPaymentIntent(38700, 'res:DRC-10458:booking:1');

    $gateway->pay($intent->id);
    $paid = $gateway->retrievePaymentIntent($intent->id);

    expect($paid->status)->toBe('succeeded')
        ->and($paid->card?->brand)->toBe('visa')
        ->and($paid->card?->last4)->toBe('4242')
        ->and($paid->card?->funding)->toBe('credit')
        ->and($paid->paymentMethodId)->toStartWith('pm_fake_');
});

it('can decline the customer\'s card', function () {
    $gateway = new FakePaymentGateway;
    $intent = $gateway->createPaymentIntent(38700, 'res:DRC-10458:booking:1');

    $gateway->decline($intent->id);

    expect($gateway->retrievePaymentIntent($intent->id))
        ->status->toBe('requires_payment_method')
        ->declineCode->toBe('card_declined');
});

it('creates one customer per idempotency key', function () {
    $gateway = new FakePaymentGateway;

    $a = $gateway->createCustomer('Jordan A. Reyes', 'jordan.reyes@example.com', '(555) 010-0142', 'customer:1');
    $b = $gateway->createCustomer('Jordan A. Reyes', 'jordan.reyes@example.com', '(555) 010-0142', 'customer:1');

    expect($a)->toStartWith('cus_fake_')->toBe($b);
});
