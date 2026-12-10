<?php

namespace App\Domain\Customers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** QA item 14: block / unblock a customer. Blocked customers cannot book online or by phone (Customers::forRenter). */
final class CustomerBlocks
{
    public function block(Customer $customer, User $by, string $reason): void
    {
        $this->authorise($by);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['blockReason' => 'Write why this customer is blocked.']);
        }
        $customer->update(['blocked_at' => now(), 'blocked_reason' => mb_substr($reason, 0, 500), 'blocked_by' => $by->id]);
        activity()->performedOn($customer)->causedBy($by)->log('Customer blocked: '.$customer->blocked_reason);
    }

    public function unblock(Customer $customer, User $by): void
    {
        $this->authorise($by);
        $customer->update(['blocked_at' => null, 'blocked_reason' => null, 'blocked_by' => null]);
        activity()->performedOn($customer)->causedBy($by)->log('Customer unblocked');
    }

    private function authorise(User $by): void
    {
        if (! $by->can('customers.block')) {
            throw new AuthorizationException('Only the Owner or a Manager can block a customer.');
        }
    }
}
