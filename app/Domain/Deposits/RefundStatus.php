<?php

namespace App\Domain\Deposits;

enum RefundStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Canceled = 'canceled';

    public static function fromStripe(string $status): self
    {
        return match ($status) {
            'succeeded' => self::Succeeded,
            'failed' => self::Failed,
            'canceled' => self::Canceled,
            default => self::Pending,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'On its way',
            self::Succeeded => 'Refunded',
            self::Failed => 'Failed',
            self::Canceled => 'Canceled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Succeeded => 'success',
            self::Pending => 'warning',
            self::Failed => 'error',
            self::Canceled => 'neutral',
        };
    }

    /** Money that left, or is leaving, the business. */
    public function counts(): bool
    {
        return in_array($this, [self::Pending, self::Succeeded], true);
    }
}
