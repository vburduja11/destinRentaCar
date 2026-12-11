<?php

namespace App\Enums;

enum StaffRole: string
{
    /** SEO, marketing and technical (SEO phase 2). Above the owner; given only by seeder or `agency:grant`. */
    case Agency = 'Agency';

    case Owner = 'Owner';
    case Manager = 'Manager';
    case CounterStaff = 'Counter staff';

    /** @return list<self> Roles the owner may give in Settings › Staff (never Agency). */
    public static function assignable(): array
    {
        return [self::Owner, self::Manager, self::CounterStaff];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
