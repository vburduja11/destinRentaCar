<?php

namespace App\Domain\Settings;

enum SettingGroup: string
{
    case Business = 'business';
    case Drivers = 'drivers';
    case Money = 'money';
    case Trip = 'trip';
    case Booking = 'booking';
    case Messages = 'messages';
    case Delivery = 'delivery';
    case System = 'system';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
