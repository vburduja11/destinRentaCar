<?php

namespace App\Http\Controllers\Payments;

use App\Domain\Payments\InvalidWebhook;
use App\Domain\Payments\PaymentGateway;
use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** POST /stripe/webhook: check the signature, save the event once, queue the work, answer fast. */
class StripeWebhookController
{
    public function __invoke(Request $request, PaymentGateway $gateway): Response
    {
        try {
            $event = $gateway->webhookEvent($request->getContent(), (string) $request->header('Stripe-Signature'));
        } catch (InvalidWebhook) {
            return response('Invalid signature', 400);
        }

        $saved = StripeEvent::firstOrCreate(
            ['stripe_id' => $event->id],
            ['type' => $event->type, 'object_id' => $event->objectId, 'payload' => $event->payload],
        );

        if ($saved->wasRecentlyCreated) {
            ProcessStripeEvent::dispatch($saved->id);
        }

        return response('ok');
    }
}
