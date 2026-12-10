<?php

namespace App\Domain\Payments;

use App\Domain\Settings\Policy;

/**
 * Rule 19 "Payment options": which wallets the Payment Element offers, and the "We accept" line.
 * Card is always on (spec §10); while the rule is not set, everything Stripe offers on card stays on.
 * Credit vs debit cannot be filtered before the renter types the card; a Stripe Radar rule can block one.
 */
final class PaymentMethods
{
    private const LABELS = ['card' => 'credit cards', 'debit' => 'debit cards', 'apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay'];

    public function __construct(private readonly Policy $policy) {}

    /** @return array{applePay: 'auto'|'never', googlePay: 'auto'|'never'} */
    public function wallets(): array
    {
        $set = $this->set();

        return [
            'applePay' => $set === null || in_array('apple_pay', $set, true) ? 'auto' : 'never',
            'googlePay' => $set === null || in_array('google_pay', $set, true) ? 'auto' : 'never',
        ];
    }

    /** "Credit cards, debit cards and Apple Pay", or null while rule 19 is not set. */
    public function accepted(): ?string
    {
        $set = $this->set();
        if ($set === null) {
            return null;
        }
        $names = array_values(array_map(fn (string $k) => self::LABELS[$k], array_filter(array_keys(self::LABELS), fn (string $k) => in_array($k, $set, true))));
        if ($names === []) {
            return null;
        }
        $last = array_pop($names);

        return ucfirst($names === [] ? $last : implode(', ', $names).' and '.$last);
    }

    /** @return list<string>|null */
    private function set(): ?array
    {
        $value = $this->policy->get('money.payment_methods');

        return is_array($value) && $value !== [] ? array_values(array_map('strval', $value)) : null;
    }
}
