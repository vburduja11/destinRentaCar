<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Loads Florida ZIP points (US Census ZCTA) for delivery distances. Safe to re-run. */
#[Signature('places:import-zips {file? : CSV with zip,latitude,longitude (default: database/data/fl-zcta-2023.csv)}')]
#[Description('Import Florida ZIP code points for delivery zones')]
class ImportZipCodes extends Command
{
    public function handle(): int
    {
        $file = $this->argument('file') ?: database_path('data/fl-zcta-2023.csv');

        if (! is_readable($file) || ($handle = fopen($file, 'r')) === false) {
            $this->error("Can't read {$file}");

            return self::FAILURE;
        }

        fgetcsv($handle);
        $rows = [];
        $now = now();
        while (($row = fgetcsv($handle)) !== false) {
            [$zip, $lat, $lng] = $row + [null, null, null];
            if (preg_match('/^3[2-4]\d{3}$/', (string) $zip)) {
                $rows[] = ['zip' => $zip, 'state' => 'FL', 'latitude' => $lat, 'longitude' => $lng, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        fclose($handle);

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('zip_codes')->upsert($chunk, ['zip'], ['latitude', 'longitude', 'updated_at']);
        }

        $this->info(count($rows).' Florida ZIP codes imported.');

        return self::SUCCESS;
    }
}
