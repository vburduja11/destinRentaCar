<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class ZipCodeSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('places:import-zips');
    }
}
