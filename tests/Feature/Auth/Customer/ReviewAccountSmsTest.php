<?php

use App\Notifications\CustomerLoginOtpNotification;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/*
 * Store review accounts (config dahab-review) use made-up
 * numbers: the sms channel never texts them, every other number as before.
 */

it('never texts a store review number, and texts every other number', function () {
    $sent = new class implements SmsSender
    {
        public array $to = [];

        public function send(string $to, string $message): void
        {
            $this->to[] = $to;
        }
    };
    app()->instance(SmsSender::class, $sent);
    config(['dahab-review.phones' => ['+201000000100']]);

    Notification::route('sms', '+201000000100')->notify(new CustomerLoginOtpNotification('424242', 'en'));
    Notification::route('sms', '+201000000300')->notify(new CustomerLoginOtpNotification('424242', 'en'));

    expect($sent->to)->toBe(['+201000000300']);
});
