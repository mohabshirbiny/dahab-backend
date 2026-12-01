<?php

namespace App\Actions\Listings;

use App\Actions\Auth\Shared\RecordAuditLogAction;
use App\Actions\Listings\Concerns\MovesListing;
use App\Enums\AuditEvent;
use App\Enums\InboxLinkKind;
use App\Enums\ListingDecision;
use App\Enums\ListingMediaKind;
use App\Enums\ListingState;
use App\Enums\StaffNoticeKind;
use App\Exceptions\DomainApiException;
use App\Models\Customer;
use App\Models\Listing;
use App\Notifications\ListingDecisionNotification;
use App\Support\Controls\Controls;
use App\Support\Listings\ListingTransitions;
use App\Support\Notices\WorkNotices;
use App\Support\ReviewAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Send a draft, or a listing sent back for changes, to Dahab's review
 * (spec 010 US1/US4, FR-013; Part 2 §3 submit). It must be complete: enough
 * photos, a description, and a karat, piece type and at least one branch
 * that are still enabled — reference data may have changed since the draft.
 */
final class SubmitListingAction
{
    use MovesListing;

    private const STORE_REVIEW_NOTE = 'Store review account: published without staff review.';

    public function __construct(
        private readonly ListingTransitions $transitions,
        private readonly RecordAuditLogAction $audit,
    ) {}

    public function handle(Customer $seller, string $listingId): Listing
    {
        // Ownership under the seller's own row isolation: 404 for anyone else's listing.
        Listing::query()->where('seller_id', $seller->customer_id)->findOrFail($listingId);

        return DB::transaction(function () use ($seller, $listingId) {
            $listing = $this->lockListing($listingId);

            // Spec 019 US7: nothing new goes to review while the category (or everything) is stopped.
            app(Controls::class)->assertCanList($listing->category);

            // The state first: a listing that cannot be submitted is a 409, whatever it lacks.
            if (! $this->transitions->allows($listing->state, ListingState::IN_REVIEW)) {
                throw DomainApiException::illegalListingTransition();
            }

            $minimum = (int) config('dahab-listings.min_photos.'.$listing->category->value);
            if ($listing->media()->where('kind', ListingMediaKind::PHOTO->value)->count() < $minimum) {
                throw DomainApiException::photoRequired($minimum);
            }

            $length = mb_strlen(trim((string) $listing->description));
            $min = (int) config('dahab-listings.description_min');
            if ($length < $min || $length > (int) config('dahab-listings.description_max')) {
                throw ValidationException::withMessages(['description' => ["Describe the piece in at least {$min} characters before sending it for review."]]);
            }

            if (! $listing->pieceType()->where('is_enabled', true)->exists()) {
                throw ValidationException::withMessages(['piece_type_id' => ['This type of piece is no longer accepted. Choose another.']]);
            }

            if ($listing->karat_code !== null && ! $listing->karat()->where('is_enabled', true)->exists()) {
                throw ValidationException::withMessages(['karat_code' => ['This karat is no longer accepted for new listings.']]);
            }

            if (! $listing->branches()->where('branch.is_enabled', true)->exists()) {
                throw DomainApiException::branchOptionsRequired();
            }

            $listing = $this->moveListing($listing, ListingState::IN_REVIEW, $seller, null);

            // A store reviewer's account: published at once, in the seller's name, no staff review.
            if (ReviewAccounts::is($seller)) {
                return $this->publishForStoreReview($listing, $seller);
            }

            // Spec 026 E3: the reviewers' bell, after commit.
            WorkNotices::record(StaffNoticeKind::WORK_LISTING, $listing->listing_id);

            return $listing;
        });
    }

    /** in_review → live as the seller, audited as an approval, and the seller told as usual. */
    private function publishForStoreReview(Listing $listing, Customer $seller): Listing
    {
        $listing = $this->moveListing($listing, ListingState::LIVE, $seller, null, self::STORE_REVIEW_NOTE);

        $this->audit->execute(
            AuditEvent::LISTING_APPROVED,
            'success',
            ['state' => ListingState::LIVE->value, 'seller_id' => $listing->seller_id, 'store_review_account' => true],
            entityType: 'listing',
            entityId: $listing->listing_id,
            actorCustomerId: $seller->customer_id,
            before: ['state' => ListingState::IN_REVIEW->value],
            reason: self::STORE_REVIEW_NOTE,
        );

        $listing->loadMissing('pieceType');
        $notification = new ListingDecisionNotification(ListingDecision::APPROVED, $listing->title(), $listing->title(arabic: true), null);
        $notification->linkTo(InboxLinkKind::LISTING, $listing->listing_id);
        DB::afterCommit(fn () => $seller->notify($notification));

        return $listing;
    }
}
