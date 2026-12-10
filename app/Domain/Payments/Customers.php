<?php

namespace App\Domain\Payments;

use App\Models\Customer;

/** One customer per email, with one Stripe Customer (online checkout and phone bookings). */
final class Customers
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function forRenter(Renter $renter): Customer
    {
        $customer = Customer::query()->lockForUpdate()->firstWhere('email', $renter->email)
            ?? Customer::create(['name' => $renter->name, 'email' => $renter->email, 'phone' => $renter->phone]);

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
