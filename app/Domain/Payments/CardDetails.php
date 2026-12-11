<?php

namespace App\Domain\Payments;

/** All we ever keep about a card: never the number or the security code. */
final readonly class CardDetails
{
    public function __construct(
        public string $brand,
        public string $last4,
        public ?int $expMonth = null,
        public ?int $expYear = null,
        public ?string $funding = null,
        /** The name Stripe returns with the card (wallets and billing details): compared, never stored. */
        public ?string $holderName = null,
    ) {}

    /** "Visa ending 4242" */
    public function label(): string
    {
        return self::brandName($this->brand).' ending '.$this->last4;
    }

    public static function brandName(string $brand): string
    {
        return match ($brand) {
            'amex' => 'American Express',
            'diners' => 'Diners Club',
            'jcb' => 'JCB',
            'unionpay' => 'UnionPay',
            default => ucfirst($brand),
        };
    }
}
