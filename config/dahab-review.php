<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Store review accounts
    |--------------------------------------------------------------------------
    | Google Play / App Store reviewers cannot receive our SMS and cannot wait
    | on staff. For the phone numbers listed here (E.164, comma separated):
    | no SMS is ever sent (the numbers may be made up); the new-device sign-in
    | code is `code` instead of a random one (only when `code` is six digits;
    | the password is still required); and a piece the account sends for
    | review goes live at once (App\Support\ReviewAccounts).
    | Off while the list is empty. Never list a real customer's number.
    */

    'phones' => array_values(array_filter(array_map('trim', explode(',', (string) env('DAHAB_REVIEW_PHONES', ''))))),

    'code' => env('DAHAB_REVIEW_OTP'),

];
