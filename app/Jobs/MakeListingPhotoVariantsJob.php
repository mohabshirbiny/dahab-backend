<?php

namespace App\Jobs;

use App\Services\ListingPhotoVariants;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Make the smaller copies of a just-uploaded listing photo, so the first
 * buyer does not wait for them (docs/features/listing-photo-sizes.md). If the
 * job never runs, the first read makes them instead.
 */
class MakeListingPhotoVariantsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $storageRef) {}

    public function handle(ListingPhotoVariants $variants): void
    {
        $variants->make($this->storageRef);
    }
}
