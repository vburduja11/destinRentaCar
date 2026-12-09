<?php

namespace App\Domain\Settings;

/**
 * Live Stripe keys stay off while any rule needs approval.
 * The Owner can override (with a reason, logged).
 */
final class LiveStripeKeysGuard
{
    public function __construct(private readonly Policy $policy) {}

    public function allows(?string $secretKey): bool
    {
        if (! self::isLiveKey($secretKey)) {
            return true;
        }

        return $this->policy->allRulesApproved()
            || $this->policy->get('system.live_keys_override') === true;
    }

    public static function isLiveKey(?string $secretKey): bool
    {
        return is_string($secretKey) && str_contains($secretKey, '_live_');
    }
}
