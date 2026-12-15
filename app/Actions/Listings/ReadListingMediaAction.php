<?php

namespace App\Actions\Listings;

use App\Enums\ListingMediaKind;
use App\Enums\ListingPhotoSize;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Services\IdentityDocumentStorage;
use App\Services\ListingPhotoVariants;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One media file of a listing, decrypted and streamed chunk by chunk
 * (spec 010 FR-010, FR-011, research R7). Who may see what is decided by the
 * database scope of the caller: the market scope returns only public media
 * of live listings, a seller only their own, staff everything. The market
 * caller also asks for `$publicOnly`, so the rule does not rest on the scope
 * alone. A party to an order (order scope, `$publicMediaOnly`) sees the
 * piece's public media whatever the listing's state. Never cached: a file is gone the moment its listing leaves the
 * market.
 *
 * `$size` asks for a smaller WebP copy of a photo (docs/features/listing-photo-sizes.md);
 * other kinds, and a photo that cannot be resized, are served as they are.
 */
final class ReadListingMediaAction
{
    public function __construct(
        private readonly IdentityDocumentStorage $storage,
        private readonly ListingPhotoVariants $variants,
    ) {}

    public function handle(string $listingId, string $mediaId, bool $publicOnly = false, ?string $sellerId = null, bool $publicMediaOnly = false, ?ListingPhotoSize $size = null): StreamedResponse
    {
        $listing = Listing::query()
            ->when($publicOnly, fn ($q) => $q->publiclyVisible())
            ->when($sellerId !== null, fn ($q) => $q->where('seller_id', $sellerId))
            ->findOrFail($listingId);

        $media = ListingMedia::query()
            ->where('listing_id', $listing->listing_id)
            ->when($publicOnly || $publicMediaOnly, fn ($q) => $q->where('is_private', false))
            ->findOrFail($mediaId);

        $ref = $media->storage_ref;
        $mime = $media->mime;

        if ($size !== null && $media->kind === ListingMediaKind::PHOTO && in_array($mime, ListingPhotoVariants::SOURCE_MIMES, true)) {
            $variant = $this->variants->ensure($ref, $size);

            if ($variant !== null) {
                [$ref, $mime] = [$variant, ListingPhotoVariants::MIME];
            }
        }

        $storage = $this->storage;

        // The callback runs after the request's database scope has ended: it reads the disk only.
        return response()->stream(function () use ($storage, $ref) {
            foreach ($storage->readChunked($ref) as $chunk) {
                echo $chunk;
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
