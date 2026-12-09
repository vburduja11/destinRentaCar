<?php

namespace App\Domain\Agreements;

enum AgreementStatus: string
{
    case Waiting = 'waiting';
    case Signed = 'signed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting to sign',
            self::Signed => 'Signed',
            self::Voided => 'Voided',
        };
    }

    /** Tone for <x-status-badge>. */
    public function tone(): string
    {
        return match ($this) {
            self::Waiting => 'warning',
            self::Signed => 'success',
            self::Voided => 'neutral',
        };
    }
}
