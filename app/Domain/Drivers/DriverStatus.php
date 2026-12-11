<?php

namespace App\Domain\Drivers;

/** A driver's license check (Figma 315:1877 states; rule 22: staff check by hand). */
enum DriverStatus: string
{
    case Draft = 'draft';             // entered online, not paid yet
    case Pending = 'pending';         // waiting for staff check
    case Approved = 'approved';
    case NeedsPhoto = 'needs_photo';
    case Rejected = 'rejected';
    case Expired = 'expired';         // the nightly check found the license or insurance ends before the trip does

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Not sent yet',
            self::Pending => 'Waiting for check',
            self::Approved => 'License OK',
            self::NeedsPhoto => 'Needs a new photo',
            self::Rejected => 'Not approved',
            self::Expired => 'Expired: needs a new document',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Pending => 'info',
            self::Approved => 'success',
            self::NeedsPhoto => 'warning',
            self::Rejected => 'error',
            self::Expired => 'warning',
        };
    }
}
