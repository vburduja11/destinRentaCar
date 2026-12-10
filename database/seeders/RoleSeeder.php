<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Staff roles and permissions (Notion I4 role table). */
class RoleSeeder extends Seeder
{
    /** @var array<string, list<StaffRole>> */
    public const PERMISSIONS = [
        'settings.view' => [StaffRole::Owner, StaffRole::Manager],
        'settings.edit' => [StaffRole::Owner, StaffRole::Manager],   // Manager: "edit, not approve"
        'settings.approve' => [StaffRole::Owner],
        'fleet.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],
        'fleet.manage' => [StaffRole::Owner, StaffRole::Manager],          // fleet, extras, zones; counter staff view only
        'drivers.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],   // queue + license photos; who decides is rule 22
        'agreements.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff], // list, detail, sign at the counter
        'inspections.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff], // list, wizard, return compare, add return charges
        'agreements.void' => [StaffRole::Owner, StaffRole::Manager],                          // Figma A08b: "Manager or Owner only"
        'payments.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],    // Payments & deposits list; place a deposit hold at pickup
        'deposits.settle' => [StaffRole::Owner, StaffRole::Manager],                          // capture or release; counter staff = needs client approval (Notion I4)
        'refunds.create' => [StaffRole::Owner, StaffRole::Manager],                           // same: counter staff refunds wait for the owner's decision
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (StaffRole::names() as $name) {
            Role::findOrCreate($name, 'web');
        }

        foreach (self::PERMISSIONS as $permission => $roles) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (StaffRole::cases() as $role) {
            $granted = array_keys(array_filter(self::PERMISSIONS, fn (array $roles) => in_array($role, $roles, true)));
            Role::findByName($role->value, 'web')->syncPermissions($granted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
