<?php

namespace App\Http\Requests\Identity;

use App\Enums\UploadPurpose;
use App\Http\Middleware\EnsureCustomerStanding;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CreateUploadRequest',
    description: 'multipart/form-data',
    required: ['purpose', 'file'],
    properties: [
        new OA\Property(property: 'purpose', type: 'string', enum: ['identity', 'topup_receipt', 'listing_photo', 'listing_video', 'listing_invoice', 'stone_certificate', 'dispute_photo', 'proxy_id'], description: '`identity` is open to customers waiting for verification; `dispute_photo` (spec 014) needs a verified customer, suspended or not; every other purpose needs a verified, non-suspended customer (403 verification_required / account_suspended). `dispute_photo` and `proxy_id` (spec 014): JPEG/PNG/WebP up to 8 MB. Types and sizes: `identity` and `listing_photo` JPEG/PNG/WebP up to 8 MB (`listing_photo` at least 800 px on its shorter side, else 422 validation_failed on `file`); `topup_receipt`, `listing_invoice` and `stone_certificate` also PDF, up to 8 MB; `listing_video` MP4/MOV/WebM up to 50 MB (spec 010).'),
        new OA\Property(property: 'file', type: 'string', format: 'binary', description: '`identity`: JPEG, PNG or WebP image. `topup_receipt`: the same images or a PDF. Size limited by `dahab-identity.max_upload_kb`.'),
    ],
)]
class StoreUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $purpose = UploadPurpose::tryFrom((string) $this->input('purpose')) ?? UploadPurpose::IDENTITY;

        return [
            'purpose' => ['required', Rule::enum(UploadPurpose::class)->except([UploadPurpose::BANK_MOVEMENT_PROOF])],
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', $purpose->allowedMimes()),
                'max:'.$purpose->maxKilobytes(),
                ...($purpose === UploadPurpose::LISTING_PHOTO ? [$this->minimumPhotoSize(...)] : []),
            ],
        ];
    }

    /**
     * A listing photo must be at least `dahab-listings.photo_min_side_px` on its shorter side
     * (docs/features/listing-photo-sizes.md): a smaller one looks soft on the piece page. Only
     * readable images are measured; the `mimes` rule refuses anything else.
     */
    private function minimumPhotoSize(string $attribute, mixed $value, Closure $fail): void
    {
        $size = $value instanceof UploadedFile ? @getimagesize((string) $value->getRealPath()) : false;
        $min = (int) config('dahab-listings.photo_min_side_px');

        if ($size !== false && min($size[0], $size[1]) < $min) {
            $fail("This photo is too small ({$size[0]} × {$size[1]} pixels). Use a photo at least {$min} pixels on each side; a photo taken with a phone camera is fine.");
        }
    }

    /**
     * A top-up receipt is part of adding money, so it takes the trade gate
     * (spec 009 FR-008, FR-018a, research R6); the route stays open for
     * identity uploads by customers waiting for verification. Runs before
     * anything is stored.
     */
    protected function passedValidation(): void
    {
        // Spec 010: listing media is part of selling, so it takes the trade gate too.
        $purpose = UploadPurpose::from($this->validated('purpose'));
        if ($purpose->requiresTrade()) {
            EnsureCustomerStanding::assert($this->user('customer'), 'trade');
        } elseif ($purpose->requiresVerified()) {
            // Spec 014: a dispute photo — a suspended customer may still report a problem.
            EnsureCustomerStanding::assert($this->user('customer'), 'verified');
        }
    }
}
