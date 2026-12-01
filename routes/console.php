<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every task's overlap lock expires after a few minutes (not Laravel's default 24 hours), so a run
// cut off half way (the host may stop a process) holds the task back for minutes, not a day.

// The gold price feed (spec 005, Technical Spec Part 4 §1), every 5 seconds.
// Needs `php artisan schedule:run` every minute in every environment (it then
// stays up through the minute to repeat the sub-minute task).
Schedule::command('pricing:pull-feed')->everyFiveSeconds()->withoutOverlapping(1);

// The seller-reply sweep (spec 011 FR-018, Part 2 §11): queued buy requests past
// their reply deadline are released and refunded, one per transaction.
Schedule::command('buy-requests:expire')->everyMinute()->withoutOverlapping(10);

// The order deadlines (spec 012 research R14, Part 2 §11): missed delivery, unpaid
// balance, the seller-return window, reminders and the cancellation threshold.
Schedule::command('orders:sweep')->everyMinute()->withoutOverlapping(10);

// The withdrawal-pause expiry (spec 013 FR-015, Part 2 §11): tell each customer
// once that their pause has ended.
Schedule::command('withdrawals:sweep')->everyMinute()->withoutOverlapping(10);

// Tax invoice and credit note PDFs still missing (spec 016 FR-023a): those
// issued while Dahab's details were incomplete, or whose job gave up.
Schedule::command('invoices:render-pending')->everyFiveMinutes()->withoutOverlapping(30);

// Spec 017: listing reports of pieces that left the market, closed and their reporters told.
Schedule::command('listing-reports:close-gone')->everyFiveMinutes()->withoutOverlapping(30);

// Expired Idempotency-Key records (spec 007 research R2; kept 24 h).
Schedule::command('idempotency:prune')->hourly()->withoutOverlapping(30);

// Spec 023: commission credits past their date expire, and a referral whose friend never sold in
// time lapses (research R2, R22).
Schedule::command('commission-credits:expire')->hourly()->withoutOverlapping(30);

// Spec 023 R23: the healer for a lost referral-reward job.
Schedule::command('referrals:reward-pending')->everyFiveMinutes()->withoutOverlapping(30);

// Spec 023 R18: listing views are kept for listing.view_retention_days.
Schedule::command('listing-views:prune')->daily()->withoutOverlapping(120);

// Spec 026 D26-5: read Dashboard work notices are kept 30 days.
Schedule::command('staff-notices:prune')->daily()->withoutOverlapping(120);
