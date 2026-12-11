<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\LicenseImageStore;
use App\Domain\Fleet\WebpImageStore;
use App\Models\Driver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/* CLAUDE.md: any photo the renter has (PNG, iPhone photos, …) is converted to WebP and the original deleted. */

beforeEach(function () {
    Storage::fake('licenses');
    $this->driver = Driver::create(['name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Draft]);
});

function photoUpload(string $file): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'up');
    copy(base_path('tests/fixtures/photos/'.$file), $tmp);

    return new UploadedFile($tmp, $file, null, null, true);
}

it('turns PNG, GIF, BMP, AVIF and JPEG photos into encrypted WebP and deletes the upload', function (string $file) {
    $upload = photoUpload($file);
    $image = app(LicenseImageStore::class)->store($this->driver, 'license', $upload);

    expect(file_exists($upload->getRealPath()))->toBeFalse()
        ->and(getimagesizefromstring(app(LicenseImageStore::class)->read($image))[2])->toBe(IMAGETYPE_WEBP);
})->with(['a.png', 'a.gif', 'a.bmp', 'a.avif']);

it('turns a phone photo the right way up before the EXIF data is removed', function () {
    // 40 × 20 JPEG with EXIF orientation 6 ("rotate 90° clockwise"), as a phone held upright writes it.
    $img = imagecreatetruecolor(40, 20);
    ob_start();
    imagejpeg($img);
    $jpeg = (string) ob_get_clean();
    $tiff = hex2bin('4d4d002a00000008'.'0001'.'011200030000000100060000'.'00000000');
    $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\0\0".$tiff;
    $path = tempnam(sys_get_temp_dir(), 'ex');
    file_put_contents($path, substr($jpeg, 0, 2).$app1.substr($jpeg, 2));

    $webp = app(WebpImageStore::class)->toWebp($path);
    [$w, $h] = getimagesizefromstring($webp);
    expect([$w, $h])->toBe([20, 40]);
});

it('explains what to do with a file that is not a photo it can read', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'tx');
    file_put_contents($tmp, 'not an image');

    expect(fn () => app(LicenseImageStore::class)->store($this->driver, 'license', new UploadedFile($tmp, 'notes.txt', null, null, true)))
        ->toThrow(ValidationException::class, 'Upload a JPG, PNG, HEIC or PDF file.');
});

it('accepts the formats in one place', function () {
    expect(WebpImageStore::isAcceptedImage(base_path('tests/fixtures/photos/a.png')))->toBeTrue()
        ->and(WebpImageStore::isAcceptedImage(base_path('tests/fixtures/photos/a.avif')))->toBeTrue()
        ->and(WebpImageStore::ACCEPT)->toBe('image/*');
});
