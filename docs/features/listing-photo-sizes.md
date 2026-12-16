# Listing photo sizes

> File: `docs/features/listing-photo-sizes.md` · Branch: `claude/product-images-pixelated-7f54e1` (Backend worktree); Flutter on `main`, uncommitted
> Status: done · Date: 2026-12-16

## Goal

Listing photos looked pixelated (jagged edges) on the piece page and the cards. The API streamed the original photo
(often 3,000–4,000 px, up to 8 MB) for every box, even a 96-point card, and Flutter Web drew it scaled down several
times at paint time, which aliases thin edges. The Backend now serves smaller copies, and the app asks for the one
that fits and decodes it at the box's size.

## Impact Summary

```
Backend:      YES — WebP copies made after upload (queued) or on first read, served with ?size=
Database:     NO  — a copy's key is derived from the original's storage_ref
API:          YES — optional ?size=thumb|large on three media endpoints (non-breaking)
Dashboard:    NO  — staff review the originals; /dashboard media endpoints unchanged
Customer App: YES — ApiImage asks for thumb/large and decodes at the box's pixel size
Auth:         NO
Permissions:  NO
```

## Backend Impact

- `App\Enums\ListingPhotoSize` — `thumb` (≤ 480 px wide) and `large` (≤ 1280 px wide), height ≤ 2× width; never upscaled.
- `App\Services\ListingPhotoVariants` — decodes the original (JPEG/PNG/WebP, ≤ `dahab-listings.photo_variant_max_pixels`
  = 40 MP), applies the EXIF orientation, resamples with `imagecopyresampled`, writes WebP at
  `dahab-listings.photo_variant_quality` (82) and stores it chunk-encrypted beside the original as
  `….thumb.encs` / `….large.encs` (`IdentityDocumentStorage::putChunkedFile`). Re-encoding drops all other metadata,
  location included. A photo that cannot be decoded is served as it is (logged at `notice`, below Sentry's level).
- `App\Jobs\MakeListingPhotoVariantsJob` — queued by `CreateCustomerUploadAction` for every `listing_photo` upload.
- `ReadListingMediaAction` takes `?ListingPhotoSize $size`; for a photo it serves the copy (made on the spot if missing —
  this is how photos uploaded before this change get theirs), `Content-Type: image/webp`. Other kinds ignore it.
- Removing a listing photo (`AttachesListingMedia::removeMedia`) also deletes its copies after commit.
- A free relist shares the original's `storage_ref`, so it shares the copies too.

## Database Impact

None. No backfill is needed: the first read of each size makes the copy.

## API Changes

`size` (query, optional, `thumb|large`) on:

- `GET /market/listings/{listing}/media/{media}`
- `GET /customer/me/listings/{listing}/media/{media}`
- `GET /customer/me/orders/{order}/media/{media}`

Without it, the original as before. Another value → `422 validation_failed`. Ignored for a video, invoice or certificate.
Classification: **non-breaking** (new optional query parameter). OpenAPI and Postman updated.

## Customer App Impact

`lib/features/shared/listing_ui.dart` `ApiImage`: appends `size=thumb` (boxes up to 120 points high) or `size=large`
to `/media/` paths, and decodes through `ResizeImage` at the box's width × device pixel ratio (cover), or within
2× the box (the full-screen viewer, `BoxFit.contain`, so zooming stays sharp). This decode-time resize is what removes the
jagged edges; the smaller copies cut download size and memory.

## Validation / Error Handling

`size` is validated on the Backend (`ListingPhotoSize::fromQuery`). Any failure to make a copy falls back to the original.

## Minimum photo size (2026-12-16, second change)

The smaller copies cannot add detail a photo does not have: a 500 × 500 web image still looks soft on a 2× screen,
which needs ~784 px across the piece page. So a new listing photo must be at least
`dahab-listings.photo_min_side_px` (800) on its **shorter** side:

- `POST /customer/me/uploads` with `purpose=listing_photo` refuses a smaller one with `422 validation_failed` on `file`
  ("This photo is too small (W × H pixels). …"), before anything is stored. Other purposes are not measured.
  Classification: **potentially breaking** (a new validation rule); the only consumer, the Flutter sell flow, was
  updated in the same change.
- Photos already uploaded are kept as they are; free relists reuse their media and are not re-checked.
- Flutter (`lib/services/image_size.dart`, `MediaKind.photoMinSide`): the picker reads the width and height from the
  file's header (JPEG / PNG / WebP, no decode) and refuses a smaller photo at once with a clear message; an unreadable
  header goes through to the Backend. A refusal at send (`fieldError('file')`) says one of the photos is too small.
  Texts in `ar_extra.dart` (AR-DRAFT).

## Tests

`tests/Feature/Listing/ListingPhotoSizesTest.php` — each size's dimensions and type, market and seller routes, no upscaling,
non-photo kinds ignored, undecodable photo served as is, unknown size refused, the job queued only for photos and
writing encrypted copies, copies deleted with the photo. `ListingMediaUploadTest` — the minimum size (square, wide,
tall, exactly 800, other purposes not measured). Flutter `test/image_size_test.dart`.
