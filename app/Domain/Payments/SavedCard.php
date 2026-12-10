<?php

namespace App\Domain\Payments;

use App\Models\Reservation;
use Illuminate\Validation\ValidationException;

/** The card saved at booking (setup_future_usage), for the deposit, changes and after-return charges. */
final readonly class SavedCard
{
    public function __construct(
        public string $customerId,
        public string $paymentMethodId,
        public ?string $brand,
        public ?string $last4,
    ) {}

    public static function for(Reservation $reservation): ?self
    {
        $customerId = $reservation->customer?->stripe_customer_id;
        $deposit = $reservation->deposits()->whereNotNull('stripe_payment_method_id')->reorder()->latest('attempt')->first();
        $payment = $reservation->payments()->where('status', PaymentStatus::Succeeded)->whereNotNull('stripe_payment_method_id')->latest('id')->first();
        $source = $deposit ?? $payment;

        if ($customerId === null || $source === null || $source->stripe_payment_method_id === null) {
            return null;
        }

        return new self($customerId, (string) $source->stripe_payment_method_id, $source->card_brand, $source->card_last4);
    }

    public static function require(Reservation $reservation, string $field = 'deposit', string $message = 'There is no saved card on this booking. Use another card for the deposit.'): self
    {
        return self::for($reservation) ?? throw ValidationException::withMessages([$field => $message]);
    }

    /** "Visa ending 4242" */
    public function label(): string
    {
        return $this->brand !== null && $this->last4 !== null ? ucfirst($this->brand).' ending '.$this->last4 : 'the card you booked with';
    }
}
