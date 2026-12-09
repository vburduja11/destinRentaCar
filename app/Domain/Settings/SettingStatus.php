<?php

namespace App\Domain\Settings;

enum SettingStatus: string
{
    case NeedsClientApproval = 'needs_client_approval';
    case Approved = 'approved';
    case NotConfigured = 'not_configured';

    public function label(): string
    {
        return match ($this) {
            self::NeedsClientApproval => 'Needs client approval',
            self::Approved => 'Approved',
            self::NotConfigured => 'Not configured',
        };
    }
}
