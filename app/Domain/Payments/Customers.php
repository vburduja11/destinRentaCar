<?php

namespace App\Domain\Payments;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** One customer per email, with one Stripe Customer (online checkout and phone bookings). */
final class Customers
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /** @param User|null $by staff making a phone booking, or null online */
    public function forRenter(Renter $renter, ?User $by = null): Customer
    {
        $customer = Customer::query()->lockForUpdate()->firstWhere('email', $renter->email)
            ?? Customer::create(['name' => $renter->name, 'email' => $renter->email, 'phone' => $renter->phone]);
        if ($customer->isBlocked()) {
            throw ValidationException::withMessages(['renter.email' => $by === null
                ? 'We can’t take this booking online. Please call us.'
                : $customer->name.' is blocked: '.$customer->blocked_reason.'. Unblock them in their profile first.']);
        }

        return $this->withStripe($customer);
    }

    public function withStripe(Customer $customer): Customer
    {
        if ($customer->stripe_customer_id === null) {
            $key = "customer:{$customer->id}:".$customer->created_at?->getTimestamp();
            $customer->stripe_customer_id = $this->gateway->createCustomer($customer->name, $customer->email, $customer->phone, $key);
            $customer->save();
        }

        return $customer;
    }
}
