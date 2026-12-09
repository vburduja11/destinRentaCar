<?php

use App\Models\ZipCode;

it('imports Florida ZIP points from the Census file', function () {
    $this->artisan('places:import-zips', ['file' => base_path('tests/fixtures/zcta-sample.csv')])
        ->expectsOutputToContain('2 Florida ZIP codes')
        ->assertSuccessful();

    expect(ZipCode::find('32550')->only(['state', 'latitude', 'longitude']))
        ->toBe(['state' => 'FL', 'latitude' => '30.3800000', 'longitude' => '-86.3300000']);
});

it('can be re-run without duplicates', function () {
    $file = base_path('tests/fixtures/zcta-sample.csv');
    $this->artisan('places:import-zips', ['file' => $file]);
    $this->artisan('places:import-zips', ['file' => $file]);

    expect(ZipCode::count())->toBe(2);
});

it('ships the full Florida file in the repo', function () {
    $lines = count(file(database_path('data/fl-zcta-2023.csv')));

    expect($lines)->toBeGreaterThan(900);
});
