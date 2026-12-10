<?php

namespace App\Console\Commands;

use App\Actions\Pricing\RecordFeedPriceAction;
use App\Contracts\GoldPriceFeed;
use App\Services\PriceFeed\GoldFeedException;
use App\Support\DatabaseActor;
use App\Support\Pricing\FeedHealth;
use App\Support\SystemActor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Read the gold price provider once (spec 005 US1). Scheduled every 5 seconds
 * in routes/console.php; runs as the system actor.
 *
 * Every failure is kept on the feed status and logged, but at that pace a
 * provider outage would use up the Sentry error budget within hours: a
 * failure is reported to Sentry when the feed stops working, and while it
 * stays down once per REPORT_EVERY_HOURS per kind of failure. The scheduler's
 * own "Scheduled command … failed" for this command never goes
 * (App\Support\Monitoring\SentryEvents).
 */
class PullGoldPriceFeed extends Command
{
    public const REPORT_EVERY_HOURS = 6;

    private const REPORTED_KEY = 'gold_feed.reported.';

    protected $signature = 'pricing:pull-feed';

    protected $description = 'Read the 24K bid and ask from the gold price provider and record them when they changed';

    public function handle(GoldPriceFeed $feed, RecordFeedPriceAction $record): int
    {
        if (! FeedHealth::configured()) {
            $this->components->info('The gold price feed is not configured; manual prices are in use.');

            return self::SUCCESS;
        }

        return DatabaseActor::elevate('system', function () use ($feed, $record) {
            try {
                $price = $record->handle($feed->fetch());
            } catch (GoldFeedException $e) {
                $started = $record->recordFailure($e->getMessage());
                Log::warning('pricing.feed.failed', ['error' => $e->getMessage()]);
                $this->reportOnce($e, $started);
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }

            $this->components->info($price === null ? 'Gold price unchanged.' : 'Gold price recorded.');

            return self::SUCCESS;
        }, SystemActor::id());
    }

    private function reportOnce(GoldFeedException $e, bool $started): void
    {
        $key = self::REPORTED_KEY.$e->kind;
        $until = now()->addHours(self::REPORT_EVERY_HOURS);

        if ($started) {
            Cache::put($key, true, $until);
        } elseif (! Cache::add($key, true, $until)) {
            return;
        }

        report($e);
    }
}
