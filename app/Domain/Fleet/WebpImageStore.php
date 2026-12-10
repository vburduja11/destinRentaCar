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
    /** Formats the server can read and turn into WebP. iPhone HEIC is turned into JPEG in the browser first. */
    public const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_AVIF];

    /**
     * For <input accept>. Plain image/* on purpose: iPhone Safari then hands over HEIC photos as JPEG.
     * (Listing .heic would make it send the HEIC itself, which the server cannot read.)
     */
    public const ACCEPT = 'image/*';

    public const MESSAGE = 'Upload a photo (JPEG, PNG, HEIC, WebP, GIF, BMP or AVIF).';

    public static function isAcceptedImage(string $path): bool
    {
        $info = is_file($path) ? @getimagesize($path) : false;

        return $info !== false && in_array($info[2], self::TYPES, true);
    }

    public function toWebp(string $source, ?int $maxEdge = null): string
    {
        $bytes = is_file($source) ? file_get_contents($source) : false;
        $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;
        $image = $info !== false && in_array($info[2], self::TYPES, true) ? @imagecreatefromstring($bytes) : false;

        if ($image === false) {
            throw new InvalidArgumentException('Only image files can be uploaded.');
        }
        $image = $this->upright($image, $source, $info[2]);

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

    /** Phones store "rotate me" in EXIF; the WebP has no EXIF, so turn the pixels now. */
    private function upright(\GdImage $image, string $source, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($source);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $turned = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };
        if ($turned instanceof \GdImage) {
            imagedestroy($image);

            return $turned;
        }

        return $image;
    }
}
