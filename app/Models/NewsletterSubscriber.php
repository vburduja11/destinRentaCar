<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A footer newsletter signup. Double opt-in: active only once confirmed by email, until unsubscribed.
 *
 * @property string $email
 * @property string $token
 * @property ?string $source
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $unsubscribed_at
 */
class NewsletterSubscriber extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $sub) {
            $sub->email = Str::lower(trim($sub->email));
            $sub->token ??= Str::random(48);
        });
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    public function status(): string
    {
        return match (true) {
            $this->unsubscribed_at !== null => 'Unsubscribed',
            $this->confirmed_at !== null => 'Confirmed',
            default => 'Waiting for confirmation',
        };
    }
}
