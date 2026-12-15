<?php

namespace App\Enums;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A smaller copy of a listing photo, asked for with `?size=` on the media
 * endpoints (docs/features/listing-photo-sizes.md). Without it the original
 * is served. Widths are in pixels; a photo is never made larger.
 */
enum ListingPhotoSize: string
{
    /** Cards and lists: a box up to ~160 points wide on a 3x screen. */
    case THUMB = 'thumb';

    /** The piece page and the full-screen viewer. */
    case LARGE = 'large';

    /** The validated `?size=` of a media request; null for the original. 422 for another value. */
    public static function fromQuery(Request $request): ?self
    {
        $size = $request->validate(['size' => ['sometimes', 'nullable', Rule::enum(self::class)]])['size'] ?? null;

        return $size === null ? null : self::from($size);
    }

    public function maxWidth(): int
    {
        return match ($this) {
            self::THUMB => 480,
            self::LARGE => 1280,
        };
    }

    /** A tall photo is bounded too, so a strip of an image cannot become huge. */
    public function maxHeight(): int
    {
        return $this->maxWidth() * 2;
    }
}
