<?php

namespace App\Domain\Deposits;

/** The deposit lifecycle from Figma 05b: scheduled → held → partly kept → released. */
enum DepositStatus: string
{
    case Scheduled = 'scheduled';
    case NeedsAction = 'needs_action';
    case Held = 'held';
    case PartlyKept = 'partly_kept';
    case Kept = 'kept';
    case Released = 'released';
    case Failed = 'failed';
    case Expired = 'expired';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::NeedsAction => 'Waiting for the renter',
            self::Held => 'Held',
            self::PartlyKept => 'Partly kept',
            self::Kept => 'Kept',
            self::Released => 'Released',
            self::Failed => 'Failed',
            self::Expired => 'Expired',
            self::Replaced => 'Replaced',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Held => 'success',
            self::NeedsAction, self::PartlyKept, self::Scheduled => 'warning',
            self::Failed, self::Expired, self::Kept => 'error',
            self::Released, self::Replaced => 'neutral',
        };
    }

    /** A hold on the card right now, or about to be once the renter finishes 3-D Secure. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Held, self::NeedsAction], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Held, self::NeedsAction];
    }
}
