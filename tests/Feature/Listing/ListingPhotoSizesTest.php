<?php

use App\Enums\ListingMediaKind;
use App\Enums\ListingPhotoSize;
use App\Jobs\MakeListingPhotoVariantsJob;
use App\Models\Customer;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Services\IdentityDocumentStorage;
use App\Services\ListingPhotoVariants;
use Database\Factories\ListingFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Listings;

uses(RefreshDatabase::class);

// docs/features/listing-photo-sizes.md: ?size=thumb|large serves a smaller
// WebP copy of a photo; without it, and for every other kind, the original.

function sizedJpeg(int $width, int $height): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor($width, $height));

    return (string) ob_get_clean();
}

function sizedUrl(string $base, Listing $listing, ListingMedia $media, string $size): string
{
    return $base."/{$listing->listing_id}/media/{$media->media_id}?size={$size}";
}

beforeEach(function () {
    Storage::fake('identity_private');
    $this->seller = Customer::factory()->verified()->create();
    $this->listing = Listing::factory()->withPhotos(1)->live()->create(['seller_id' => $this->seller->customer_id]);
    $this->original = sizedJpeg(2000, 1000);
    $this->photo = ListingFactory::attachMedia($this->listing, ListingMediaKind::PHOTO, Listings::file($this->original, 'big.jpg'), 'image/jpeg', 5);
});

it('serves a smaller webp copy of a photo for each size', function (string $size, int $width, int $height) {
    $res = Listings::as($this, $this->seller)->get(sizedUrl(Listings::SELLER_URL, $this->listing, $this->photo, $size))->assertOk();

    $info = getimagesizefromstring($res->streamedContent());

    expect($res->headers->get('Content-Type'))->toBe('image/webp')
        ->and($res->headers->get('Cache-Control'))->toContain('no-store')
        ->and([$info[0], $info[1]])->toBe([$width, $height]);
})->with([
    'thumb' => ['thumb', 480, 240],
    'large' => ['large', 1280, 640],
]);

it('serves the sized copy on the market and on an order\'s piece the same way', function () {
    $res = Listings::anonymous($this)->get(sizedUrl(Listings::MARKET_URL, $this->listing, $this->photo, 'thumb'))->assertOk();

    expect($res->headers->get('Content-Type'))->toBe('image/webp')
        ->and(getimagesizefromstring($res->streamedContent())[0])->toBe(480);
});

it('still serves the original without a size', function () {
    $res = Listings::anonymous($this)->get(Listings::MARKET_URL."/{$this->listing->listing_id}/media/{$this->photo->media_id}")->assertOk();

    expect($res->streamedContent())->toBe($this->original)
        ->and($res->headers->get('Content-Type'))->toStartWith('image/jpeg');
});

it('never makes a small photo larger', function () {
    $small = ListingFactory::attachMedia($this->listing, ListingMediaKind::PHOTO, Listings::file(sizedJpeg(300, 200), 'small.jpg'), 'image/jpeg', 6);

    $res = Listings::as($this, $this->seller)->get(sizedUrl(Listings::SELLER_URL, $this->listing, $small, 'large'))->assertOk();

    expect(array_slice(getimagesizefromstring($res->streamedContent()), 0, 2))->toBe([300, 200]);
});

it('ignores the size for a file that is not a photo', function () {
    $invoice = ListingFactory::attachMedia($this->listing, ListingMediaKind::INVOICE, Listings::pdf(), 'application/pdf');

    $res = Listings::as($this, $this->seller)->get(sizedUrl(Listings::SELLER_URL, $this->listing, $invoice, 'thumb'))->assertOk();

    expect($res->streamedContent())->toBe(Listings::pdfBytes())
        ->and($res->headers->get('Content-Type'))->toStartWith('application/pdf');
});

it('serves the original when the photo cannot be decoded', function () {
    $broken = ListingFactory::attachMedia($this->listing, ListingMediaKind::PHOTO, Listings::file('not an image', 'x.jpg'), 'image/jpeg', 6);

    $res = Listings::as($this, $this->seller)->get(sizedUrl(Listings::SELLER_URL, $this->listing, $broken, 'thumb'))->assertOk();

    expect($res->streamedContent())->toBe('not an image')
        ->and($res->headers->get('Content-Type'))->toStartWith('image/jpeg');
});

it('refuses an unknown size', function () {
    Listings::anonymous($this)->getJson(sizedUrl(Listings::MARKET_URL, $this->listing, $this->photo, 'huge'))
        ->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
});

it('makes both copies after a photo upload, stored encrypted beside the original', function () {
    Queue::fake();

    Listings::uploadToken($this, $this->seller, 'listing_photo');

    Queue::assertPushed(MakeListingPhotoVariantsJob::class, 1);

    $variants = app(ListingPhotoVariants::class);
    (new MakeListingPhotoVariantsJob($this->photo->storage_ref))->handle($variants);

    foreach (ListingPhotoSize::cases() as $size) {
        $ref = $variants->refFor($this->photo->storage_ref, $size);

        expect(Storage::disk('identity_private')->exists($ref))->toBeTrue()
            ->and(Storage::disk('identity_private')->get($ref))->toStartWith(IdentityDocumentStorage::CHUNKED_MAGIC);
    }
});

it('does not queue copies for other uploads', function () {
    Queue::fake();

    Listings::uploadToken($this, $this->seller, 'listing_invoice');

    Queue::assertNotPushed(MakeListingPhotoVariantsJob::class);
});

it('deletes the copies with the photo', function () {
    $variants = app(ListingPhotoVariants::class);
    $variants->make($this->photo->storage_ref);

    $variants->delete($this->photo->storage_ref);

    foreach (ListingPhotoSize::cases() as $size) {
        expect(Storage::disk('identity_private')->exists($variants->refFor($this->photo->storage_ref, $size)))->toBeFalse();
    }
});
