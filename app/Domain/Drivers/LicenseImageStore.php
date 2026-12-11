<?php

namespace App\Domain\Drivers;

use App\Domain\Fleet\WebpImageStore;
use App\Models\Driver;
use App\Models\LicenseImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * License and insurance photos (spec §11, CLAUDE.md): re-encoded as WebP (EXIF gone), at most 2000 px, encrypted,
 * written under a random name on the private "licenses" disk. The upload itself is deleted.
 */
class LicenseImageStore
{
    public const DISK = 'licenses';

    public const MAX_EDGE = 2000;

    public const KINDS = ['license', 'insurance'];

    public function __construct(private readonly WebpImageStore $webp) {}

    public function store(Driver $driver, string $kind, UploadedFile $file): LicenseImage
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown photo kind {$kind}.");
        }
        $source = (string) $file->getRealPath();
        $hash = DocumentPhoto::hash($source);   // of the upload as sent: no side may repeat another (DriverChecks)

        try {
            $bytes = $this->webp->toWebp($source, self::MAX_EDGE);
        } catch (InvalidArgumentException) {
            @unlink($source);
            throw ValidationException::withMessages([$kind.'Photo' => 'Upload a '.DocumentPhoto::FORMATS.' file.']);
        }
        @unlink($source);

        $size = getimagesizefromstring($bytes);
        $path = 'drivers/'.Str::random(40).'.webp.enc';
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($bytes));

        return DB::transaction(function () use ($driver, $kind, $path, $bytes, $size, $hash) {
            foreach ($driver->images()->where('kind', $kind)->get() as $old) {
                $this->delete($old);
            }

            return $driver->images()->create([
                'kind' => $kind,
                'path' => $path,
                'size' => strlen($bytes),
                'width' => $size === false ? 0 : $size[0],
                'height' => $size === false ? 0 : $size[1],
                'content_hash' => $hash,
            ]);
        });
    }

    /** The decrypted WebP bytes. Callers must log the view (see LicenseImageController). */
    public function read(LicenseImage $image): string
    {
        return Crypt::decryptString((string) Storage::disk(self::DISK)->get($image->path));
    }

    public function delete(LicenseImage $image): void
    {
        Storage::disk(self::DISK)->delete($image->path);
        $image->delete();
    }
}
