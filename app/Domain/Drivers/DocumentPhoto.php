<?php

namespace App\Domain\Drivers;

use App\Domain\Settings\Policy;

/**
 * License (front and back) and insurance card uploads (fix/input-validation): JPG, PNG, HEIC or PDF. The browser
 * turns HEIC and the first page of a PDF into a JPEG before upload, so the server only ever reads JPEG or PNG and
 * stores WebP (CLAUDE.md: originals are not kept). Each file must be large enough to read, not blank, and not the
 * same picture as another side.
 */
final class DocumentPhoto
{
    /** What the server reads (the browser converts the rest). */
    public const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG];

    /** For <input accept>: iPhone still hands over HEIC as JPEG; desktop HEIC and PDF are converted in the browser. */
    public const ACCEPT = 'image/jpeg,image/png,image/heic,image/heif,.heic,.heif,application/pdf,.pdf';

    public const FORMATS = 'JPG, PNG, HEIC or PDF';

    public function __construct(private readonly Policy $policy) {}

    public function maxMb(): int
    {
        $mb = $this->policy->get('uploads.max_mb', 16);

        return is_int($mb) && $mb > 0 ? min($mb, 16) : 16;
    }

    public function minShortSide(): int
    {
        $px = $this->policy->get('uploads.min_short_side_px', 800);

        return is_int($px) && $px > 0 ? $px : 800;
    }

    /** The first problem with this file, in plain words, or null when it is fine. */
    public function problem(string $path): ?string
    {
        if (! is_file($path) || filesize($path) === 0) {
            return 'That file did not upload. Please try again.';
        }
        if (filesize($path) > $this->maxMb() * 1024 * 1024) {
            return 'That file is over '.$this->maxMb().' MB. Try a smaller one.';
        }
        $info = @getimagesize($path);
        if ($info === false || ! in_array($info[2], self::TYPES, true)) {
            return 'Upload a '.self::FORMATS.' file.';
        }
        if (min($info[0], $info[1]) < $this->minShortSide()) {
            return 'That photo is too small to read. Take it closer, at least '.$this->minShortSide().' pixels on the short side.';
        }
        if (self::looksBlank($path)) {
            return 'That photo looks blank. Take it again with the whole card in view.';
        }

        return null;
    }

    public static function hash(string $path): ?string
    {
        return is_file($path) ? (hash_file('sha256', $path) ?: null) : null;
    }

    /** Nearly one colour all over (a lens cap, a white sheet): the brightness hardly varies across a 32 × 32 sample. */
    public static function looksBlank(string $path): bool
    {
        $bytes = @file_get_contents($path);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($image === false) {
            return false;
        }
        $small = imagescale($image, 32, 32);
        imagedestroy($image);
        if ($small === false) {
            return false;
        }
        $values = [];
        for ($x = 0; $x < 32; $x++) {
            for ($y = 0; $y < 32; $y++) {
                $rgb = imagecolorat($small, $x, $y);
                $values[] = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
            }
        }
        imagedestroy($small);
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / count($values);

        return sqrt($variance) < 4.0;
    }
}
