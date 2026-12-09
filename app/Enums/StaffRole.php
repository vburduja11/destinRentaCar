<?php

namespace App\Enums;

enum StaffRole: string
{
    case Owner = 'Owner';
    case Manager = 'Manager';
    case CounterStaff = 'Counter staff';

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
