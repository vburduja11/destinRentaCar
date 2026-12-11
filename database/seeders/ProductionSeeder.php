<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The first seed on the live server (scripts/server-init.sh --seed): roles, the Owner from ADMIN_EMAIL /
 * ADMIN_PASSWORD, the agency login when AGENCY_EMAIL is set, the 27 rules and settings ("Needs client approval"
 * until the owner answers), the ten-product catalog, the ZIP codes and the unpublished guide drafts.
 * No sample prices, sample business details, demo staff, demo cars or demo bookings. Run it once: running
 * it again sets the Owner's password back to ADMIN_PASSWORD.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            AdminUserSeeder::class,
            AgencyUserSeeder::class,
            SettingsSeeder::class,
            FleetCatalogSeeder::class,
            ZipCodeSeeder::class,
            GuideDraftsSeeder::class,
        ]);
    }
}
