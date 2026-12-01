<?php

namespace App\Support;

use App\Models\Customer;

/**
 * Store review accounts (config `dahab-review`): the phone
 * numbers Google Play / App Store reviewers sign in with. For them the
 * new-device code is the configured one and a piece sent for review goes
 * live at once, so a reviewer never waits on Dahab staff.
 */
final class ReviewAccounts
{
    public static function is(Customer $customer): bool
    {
        return is_string($customer->phone) && self::isPhone($customer->phone);
    }

    /** No SMS is ever sent to these numbers (SmsChannel): they need not be real. */
    public static function isPhone(string $phone): bool
    {
        return in_array($phone, config('dahab-review.phones') ?? [], true);
    }

    /** The fixed sign-in code for a review account, or null when none is set. */
    public static function code(Customer $customer): ?string
    {
        $code = config('dahab-review.code');

        return self::is($customer) && is_string($code) && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }
}
