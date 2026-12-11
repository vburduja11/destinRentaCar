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
        'reservations.view' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],  // list, workspace, calendar, counter
        'reservations.edit' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],  // phone bookings, pay links, approve change requests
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
        'deposits.release' => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff], // release in full: no money is taken (owner, Dec 9)
        'deposits.settle' => [StaffRole::Owner, StaffRole::Manager],                          // keep part or all of a hold (owner, Dec 9)
        'refunds.create' => [StaffRole::Owner, StaffRole::Manager],                           // money out: Owner and Manager only (owner, Dec 9)
        'customers.block' => [StaffRole::Owner, StaffRole::Manager],                          // QA item 14: block / unblock, with a reason
        'customers.privacy' => [StaffRole::Owner],                                            // Notion I8: export or anonymise on a data request
        'staff.manage' => [StaffRole::Owner],                                                 // Notion I4: Staff screen is Owner only
        'reports.view' => [StaffRole::Owner, StaffRole::Manager],                             // Figma A13: "Owner and Manager only"
        'agency.manage' => [],                                                                // SEO phase 2: the Agency area (Agency only)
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
            // Agency sits above the owner: every permission, plus the Agency area.
            $granted = $role === StaffRole::Agency
                ? array_keys(self::PERMISSIONS)
                : array_keys(array_filter(self::PERMISSIONS, fn (array $roles) => in_array($role, $roles, true)));
            Role::findByName($role->value, 'web')->syncPermissions($granted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
