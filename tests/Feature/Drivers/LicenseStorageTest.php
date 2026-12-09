<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Models\Driver;
use App\Models\LicenseImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/* Spec §11 and CLAUDE.md: license and insurance photos are WebP, encrypted, on a private disk, originals deleted. */

beforeEach(fn () => Storage::fake('licenses'));

function draftDriver(array $attributes = []): Driver
{
    return Driver::create($attributes + [
        'name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(555) 010-0142',
        'dob' => '1990-04-02', 'address' => '1 Example St, Destin, FL 32541',
        'license_number' => 'R200-123-45-6789', 'license_state' => 'Florida, USA', 'license_issued' => '2020-01-01', 'license_expires' => '2030-01-01',
        'insurer' => 'Example Mutual', 'policy_number' => 'EM-9988-7766',
        'status' => DriverStatus::Draft,
    ]);
}

it('stores a license photo as encrypted WebP on the private disk with a random name and keeps no original', function () {
    $driver = draftDriver();
    $upload = UploadedFile::fake()->image('my-license.jpg', 1200, 760);
    $original = $upload->getRealPath();

    $image = app(LicenseImageStore::class)->store($driver, 'license', $upload);

    expect($image->path)->toStartWith('drivers/')->toEndWith('.webp.enc')->not->toContain('my-license')
        ->and(file_exists($original))->toBeFalse()
        ->and(Storage::disk('licenses')->allFiles())->toBe([$image->path]);

    $raw = Storage::disk('licenses')->get($image->path);
    expect(substr($raw, 0, 4))->not->toBe('RIFF');                 // encrypted at rest

    $bytes = app(LicenseImageStore::class)->read($image);
    expect(substr($bytes, 0, 4))->toBe('RIFF')->and(substr($bytes, 8, 4))->toBe('WEBP')
        ->and($image->width)->toBe(1200)->and($image->kind)->toBe('license');
});

it('shrinks very large photos so they stay quick to check', function () {
    $image = app(LicenseImageStore::class)->store(draftDriver(), 'license', UploadedFile::fake()->image('big.png', 4000, 3000));

    expect($image->width)->toBe(2000)->and($image->height)->toBe(1500);
});

it('replaces an earlier photo of the same kind and deletes the old file', function () {
    $driver = draftDriver();
    $store = app(LicenseImageStore::class);
    $first = $store->store($driver, 'license', UploadedFile::fake()->image('a.jpg', 600, 400));
    $second = $store->store($driver, 'license', UploadedFile::fake()->image('b.jpg', 600, 400));

    expect(LicenseImage::pluck('id')->all())->toBe([$second->id]);
    Storage::disk('licenses')->assertMissing($first->path);
});

it('refuses files that are not photos', function () {
    app(LicenseImageStore::class)->store(draftDriver(), 'license', UploadedFile::fake()->create('license.pdf', 20, 'application/pdf'));
})->throws(ValidationException::class);

it('encrypts personal data at rest and shows only the last 4', function () {
    $driver = draftDriver();
    $row = (array) DB::table('drivers')->where('id', $driver->id)->first();

    foreach (['dob', 'license_number', 'policy_number', 'address'] as $column) {
        expect($row[$column])->not->toContain('1990')->not->toContain('6789')->not->toContain('7766')->not->toContain('Example St');
    }
    expect($driver->fresh()->license_number)->toBe('R200-123-45-6789')
        ->and($driver->maskedLicense())->toBe('•••• 6789')
        ->and($driver->maskedPolicy())->toBe('•••• 7766')
        ->and($driver->maskedDob())->toBe('•••• · age '.(int) floor(now()->diffInYears('1990-04-02', true)))
        ->and(Driver::whereLicense('r200 123 45 6789')->value('id'))->toBe($driver->id);
});
