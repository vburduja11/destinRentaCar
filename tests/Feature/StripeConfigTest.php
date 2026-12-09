<?php

use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;

it('binds the fake payment gateway in tests', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakePaymentGateway::class);
});

it('reads Stripe keys from env and keeps them out of the repo', function () {
    expect(config('services.stripe'))->toHaveKeys(['key', 'secret', 'webhook_secret', 'api_version']);

    $example = file_get_contents(base_path('.env.example'));
    expect($example)->toMatch('/^STRIPE_SECRET=$/m')
        ->toMatch('/^STRIPE_KEY=$/m')
        ->toMatch('/^STRIPE_WEBHOOK_SECRET=$/m');
});
