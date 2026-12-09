<?php

namespace App\Domain\Payments;

use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/** A Stripe webhook whose signature has been checked. */
final readonly class WebhookEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $objectId,
        public array $payload,
    ) {}

    /** Checks the Stripe-Signature header (HMAC with the webhook secret, 5-minute tolerance). */
    public static function verify(string $payload, string $signature, string $secret): self
    {
        if ($secret === '') {
            throw new InvalidWebhook('The Stripe webhook secret is not set.');
        }

        try {
            Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            throw new InvalidWebhook($e->getMessage(), previous: $e);
        }

        /** @var array{id: string, type: string, data?: array{object?: array{id?: string}}} $data */
        $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

        return new self($data['id'], $data['type'], $data['data']['object']['id'] ?? null, $data);
    }
}
