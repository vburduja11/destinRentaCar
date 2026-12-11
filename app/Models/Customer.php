<?php

namespace App\Models;

use App\Models\Concerns\StoresPhoneE164;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person who books, with one Stripe Customer (Notion I6). Email is stored lower-cased.
 *
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $stripe_customer_id
 */
class Customer extends Model
{
    use StoresPhoneE164;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blocked_at' => 'datetime'];
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
