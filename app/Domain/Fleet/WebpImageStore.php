<?php

namespace App\Domain\Fleet;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Every image we keep is WebP; the original is never stored (CLAUDE.md, hub Dec 9).
 */
class WebpImageStore
{
    public const QUALITY = 82;

    /** Converts an upload and stores it on the disk. Returns the stored path. */
    public function store(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $webp = $this->toWebp((string) $file->getRealPath());
        $path = trim($directory, '/').'/'.Str::random(32).'.webp';

        Storage::disk($disk)->put($path, $webp);
        @unlink((string) $file->getRealPath());

        return $path;
    }

    /** Converts an image file on disk to a WebP file (used for bundled images). */
    public function convertFile(string $source, string $destination): void
    {
        file_put_contents($destination, $this->toWebp($source));
    }

    /** Re-encodes an image as WebP (drops EXIF and anything else hidden in the file). */
    public function toWebp(string $source, ?int $maxEdge = null): string
    {
        $bytes = is_file($source) ? file_get_contents($source) : false;
        $image = $bytes !== false && @getimagesizefromstring($bytes) !== false ? @imagecreatefromstring($bytes) : false;

        if ($image === false) {
            throw new InvalidArgumentException('Only image files can be uploaded.');
        }

        if ($maxEdge !== null && max(imagesx($image), imagesy($image)) > $maxEdge) {
            $scale = $maxEdge / max(imagesx($image), imagesy($image));
            $scaled = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale));
            imagedestroy($image);
            if ($scaled === false) {
                throw new InvalidArgumentException('Only image files can be uploaded.');
            }
            $image = $scaled;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();
        imagedestroy($image);

        return $webp;
    }
}
