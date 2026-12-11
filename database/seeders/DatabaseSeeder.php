<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            AdminUserSeeder::class,
            AgencyUserSeeder::class,
            GuideDraftsSeeder::class,
            SettingsSeeder::class,
            AirportHandoffSampleSeeder::class,
            BusinessSampleSeeder::class,
            FleetCatalogSeeder::class,
            ZipCodeSeeder::class,
            SamplePricesSeeder::class,
            DemoStaffSeeder::class,
            DemoFleetSeeder::class,
            DemoBookingsSeeder::class,
        ]);
    }
}
