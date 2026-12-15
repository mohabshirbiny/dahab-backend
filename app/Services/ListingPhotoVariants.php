<?php

namespace App\Services;

use App\Enums\ListingPhotoSize;
use GdImage;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Smaller WebP copies of a listing photo (docs/features/listing-photo-sizes.md).
 * A copy is stored chunk-encrypted beside the original, under a key derived
 * from the original's (`….thumb.encs`, `….large.encs`), so a listing that
 * shares the original (a free relist) shares its copies too and no column is
 * needed. Copies are made after the upload by a queued job and, for a photo
 * that has none yet, on the first read. Re-encoding applies the EXIF
 * orientation and drops every other metadata (location included). A photo
 * that cannot be decoded is served as it is.
 */
final class ListingPhotoVariants
{
    /** The originals a copy is made from (`listing_media.mime`). */
    public const SOURCE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const MIME = 'image/webp';

    public function __construct(private readonly IdentityDocumentStorage $storage) {}

    public function refFor(string $ref, ListingPhotoSize $size): string
    {
        return preg_replace('/\.encs$/', '', $ref).'.'.$size->value.'.encs';
    }

    /** The copy's key, made now if missing; null when the photo cannot be resized (serve the original). */
    public function ensure(string $ref, ListingPhotoSize $size): ?string
    {
        $variant = $this->refFor($ref, $size);

        if (! $this->storage->exists($variant)) {
            $this->make($ref);
        }

        return $this->storage->exists($variant) ? $variant : null;
    }

    /** Make every copy that does not exist yet. */
    public function make(string $ref): void
    {
        $missing = array_values(array_filter(
            ListingPhotoSize::cases(),
            fn (ListingPhotoSize $size) => ! $this->storage->exists($this->refFor($ref, $size)),
        ));

        if ($missing === []) {
            return;
        }

        $image = $this->decode($ref);

        if ($image === null) {
            return;
        }

        try {
            foreach ($missing as $size) {
                $this->write($image, $size, $this->refFor($ref, $size));
            }
        } finally {
            imagedestroy($image);
        }
    }

    public function delete(string $ref): void
    {
        foreach (ListingPhotoSize::cases() as $size) {
            $this->storage->delete($this->refFor($ref, $size));
        }
    }

    private function decode(string $ref): ?GdImage
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'lph');

        try {
            $out = fopen($path, 'wb');
            foreach ($this->storage->readChunked($ref) as $chunk) {
                fwrite($out, $chunk);
            }
            fclose($out);

            $info = @getimagesize($path);
            $max = (int) config('dahab-listings.photo_variant_max_pixels');

            if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                || $info[0] < 1 || $info[1] < 1 || $max < $info[0] * $info[1]) {
                Log::notice('A listing photo was not resized.', ['ref' => $ref, 'reason' => $info === false ? 'unreadable' : 'type or size']);

                return null;
            }

            $image = @imagecreatefromstring((string) file_get_contents($path));

            if ($image === false) {
                Log::notice('A listing photo was not resized.', ['ref' => $ref, 'reason' => 'decode']);

                return null;
            }

            return $info[2] === IMAGETYPE_JPEG ? $this->upright($image, $path) : $image;
        } catch (Throwable $e) {
            Log::notice('A listing photo was not resized.', ['ref' => $ref, 'reason' => $e->getMessage()]);

            return null;
        } finally {
            @unlink($path);
        }
    }

    /** Apply the EXIF orientation a browser would apply to the original. */
    private function upright(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        [$angle, $flip] = match ($orientation) {
            2 => [0, IMG_FLIP_HORIZONTAL],
            3 => [180, null],
            4 => [0, IMG_FLIP_VERTICAL],
            5 => [-90, IMG_FLIP_HORIZONTAL],
            6 => [-90, null],
            7 => [90, IMG_FLIP_HORIZONTAL],
            8 => [90, null],
            default => [0, null],
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        if ($flip !== null) {
            imageflip($image, $flip);
        }

        return $image;
    }

    private function write(GdImage $image, ListingPhotoSize $size, string $variantRef): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $size->maxWidth() / $width, $size->maxHeight() / $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $copy = imagecreatetruecolor($w, $h);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagefill($copy, 0, 0, imagecolorallocatealpha($copy, 0, 0, 0, 127));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        $path = (string) tempnam(sys_get_temp_dir(), 'lpv');

        try {
            imagewebp($copy, $path, (int) config('dahab-listings.photo_variant_quality'));
            $this->storage->putChunkedFile($variantRef, $path);
        } finally {
            imagedestroy($copy);
            @unlink($path);
        }
    }
}
