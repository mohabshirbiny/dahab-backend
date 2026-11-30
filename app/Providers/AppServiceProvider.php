<?php

namespace App\Providers;

use App\Contracts\GoldPriceFeed;
use App\Exceptions\AuthApiException;
use App\Models\PersonalAccessToken;
use App\Models\Staff;
use App\Notifications\Channels\InboxChannel;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\StaffNoticeChannel;
use App\Services\PriceFeed\ProviderGoldPriceFeed;
use App\Services\Sms\HttpSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Support\DatabaseActorEvents;
use App\Support\Invoices\Documents\MpdfTaxDocumentRenderer;
use App\Support\Invoices\Documents\TaxDocumentRenderer;
use App\Support\Listings\ListingTransitions;
use App\Support\Wallet\HeldByRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerSmsSender();
        // The gold price provider (spec 005, Part 4 §1); tests fake its HTTP.
        $this->app->bind(GoldPriceFeed::class, ProviderGoldPriceFeed::class);
        // Spec 016: the bilingual tax-document PDF (tests may bind a fake).
        $this->app->bind(TaxDocumentRenderer::class, MpdfTaxDocumentRenderer::class);
        // The allowed listing moves are reference data: read once per request (spec 010).
        $this->app->scoped(ListingTransitions::class);
        // What each buy request holds now, primed once per list (spec 015 research R12).
        $this->app->scoped(HeldByRequest::class);
    }

    public function boot(): void
    {
        $this->configureRateLimiters();
        $this->configurePasswordPolicy();
        $this->registerSmsNotificationChannel();

        // Row-level security (spec 003): token owners load under a bootstrap
        // elevation; queued jobs and migrate/seed run under audited elevations.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        DatabaseActorEvents::register();
    }

    /**
     * The `sms` driver is chosen by config alone, so wiring a real provider is
     * an .env change. `log` is the default and needs no credentials.
     */
    private function registerSmsSender(): void
    {
        $this->app->singleton(SmsSender::class, function ($app) {
            $driver = (string) config('sms.default');
            $config = config('sms.drivers.'.$driver, []);

            return match ($driver) {
                'http' => new HttpSmsSender($config, (string) config('sms.from')),
                default => new LogSmsSender($config['channel'] ?? null),
            };
        });
    }

    private function registerSmsNotificationChannel(): void
    {
        Notification::resolved(function (ChannelManager $service) {
            $service->extend('sms', fn ($app) => $app->make(SmsChannel::class));
            $service->extend('inbox', fn ($app) => $app->make(InboxChannel::class));
            // Spec 021: Dashboard notices to staff.
            $service->extend('staff_notice', fn ($app) => $app->make(StaffNoticeChannel::class));
        });
    }

    private function configureRateLimiters(): void
    {
        // A signed-in staff member gets a wider bucket than a customer: the Dashboard polls its
        // badges, bell and Overview in every open tab, all against the one bucket. The sign-in,
        // MFA, refresh and reset limiters below stay as they are.
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute($user instanceof Staff ? (int) config('dahab-auth.staff_api_per_minute', 240) : 60)
                ->by($user?->getAuthIdentifier() ?: $request->ip());
        });

        // Every auth surface owns its limiter (and therefore its buckets):
        // customer register / customer login / OTP / password reset /
        // dashboard login / refresh. Throttle keys are hashed together with the
        // limiter name, so hitting one never consumes another's budget.

        $register = config('dahab-auth.rate_limits.customer_register');
        RateLimiter::for('auth.customer.register', function (Request $request) use ($register) {
            return [
                $this->limit($register['per_identity_max'], $register['per_identity_window'], 'cust-register-id:'.$this->identity($request, 'phone')),
                $this->limit($register['per_ip_max'], $register['per_ip_window'], 'cust-register-ip:'.$request->ip()),
            ];
        });

        // Registration OTP guessing. Keyed by the registration_ref (the only
        // identity the client holds at that point) and by IP. The session
        // itself also dies after `otp.max_verify_attempts` wrong codes; this
        // bucket is the cheaper outer wall.
        $registerOtp = config('dahab-auth.rate_limits.customer_register_otp');
        RateLimiter::for('auth.customer.register.otp', function (Request $request) use ($registerOtp) {
            return [
                $this->limit($registerOtp['per_session_max'], $registerOtp['per_session_window'], 'cust-register-otp-ref:'.$this->identity($request, 'registration_ref')),
                $this->limit($registerOtp['per_ip_max'], $registerOtp['per_ip_window'], 'cust-register-otp-ip:'.$request->ip()),
            ];
        });

        $registerDocuments = config('dahab-auth.rate_limits.customer_register_documents');
        RateLimiter::for('auth.customer.register.documents', function (Request $request) use ($registerDocuments) {
            return [
                $this->limit($registerDocuments['per_session_max'], $registerDocuments['per_session_window'], 'cust-register-documents-ref:'.$this->identity($request, 'registration_ref')),
                $this->limit($registerDocuments['per_ip_max'], $registerDocuments['per_ip_window'], 'cust-register-documents-ip:'.$request->ip()),
            ];
        });

        $login = config('dahab-auth.rate_limits.customer_login');
        RateLimiter::for('auth.customer.login', function (Request $request) use ($login) {
            return [
                $this->lockout($this->limit($login['per_identity_max'], $login['per_identity_window'], 'cust-login-id:'.$this->identity($request, 'phone'))),
                $this->limit($login['per_ip_max'], $login['per_ip_window'], 'cust-login-ip:'.$request->ip()),
            ];
        });

        $sLogin = config('dahab-auth.rate_limits.staff_login');
        RateLimiter::for('auth.staff.login', function (Request $request) use ($sLogin) {
            return [
                $this->lockout($this->limit($sLogin['per_identity_max'], $sLogin['per_identity_window'], 'staff-login-id:'.$this->identity($request, 'email'))),
                $this->limit($sLogin['per_ip_max'], $sLogin['per_ip_window'], 'staff-login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('customer.uploads', function (Request $request) {
            return $this->limit((int) config('dahab-identity.uploads_per_minute'), 60, 'customer-uploads:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 015: a staff member's proof uploads (bank movements), 20 a minute.
        RateLimiter::for('dashboard.uploads', function (Request $request) {
            return $this->limit(20, 60, 'dashboard-uploads:'.($request->user('staff')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 009: transfer notices per customer (research R15).
        RateLimiter::for('customer.topups', function (Request $request) {
            return $this->limit((int) config('dahab-wallet.topups_per_minute'), 60, 'customer-topups:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 010: new listings per customer, and the public market / reference reads per IP.
        RateLimiter::for('customer.listings', function (Request $request) {
            return $this->limit((int) config('dahab-listings.listings_per_minute'), 60, 'customer-listings:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 023: code checks and invitation shares per customer (codes cannot be enumerated).
        RateLimiter::for('customer.promo', function (Request $request) {
            return $this->limit((int) config('dahab-promo.promo_checks_per_minute'), 60, 'customer-promo:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 011: buy requests sent per customer.
        RateLimiter::for('customer.buy_requests', function (Request $request) {
            return $this->limit((int) config('dahab-buy-requests.send_per_minute'), 60, 'customer-buy-requests:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 013: payout accounts added and withdrawal steps per customer; the email
        // link's page per IP.
        RateLimiter::for('customer.payout_accounts', function (Request $request) {
            return $this->limit(5, 60, 'customer-payout-accounts:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('customer.withdrawals', function (Request $request) {
            return $this->limit(10, 60, 'customer-withdrawals:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 014: problems reported per customer.
        RateLimiter::for('customer.disputes', function (Request $request) {
            return $this->limit(5, 60, 'customer-disputes:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 017 (research R10): contact changes, password, sign-outs, reports.
        RateLimiter::for('customer.contact_change', function (Request $request) {
            return $this->limit(3, 3600, 'customer-contact-change:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('customer.contact_confirm', function (Request $request) {
            return $this->limit(5, 900, 'customer-contact-confirm:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('customer.password_change', function (Request $request) {
            return $this->limit(5, 900, 'customer-password-change:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('customer.session_sign_out', function (Request $request) {
            return $this->limit(10, 60, 'customer-session-sign-out:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('customer.listing_reports', function (Request $request) {
            return $this->limit(10, 86400, 'customer-listing-reports:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Wallet statement PDF (item 10): each one renders a document.
        RateLimiter::for('customer.statement_pdf', function (Request $request) {
            return $this->limit(10, 60, 'customer-statement-pdf:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        // Spec 018: ratings per customer.
        RateLimiter::for('customer.ratings', function (Request $request) {
            return $this->limit(10, 60, 'customer-ratings:'.($request->user('customer')?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('public.email_change', function (Request $request) {
            return $this->limit(10, 60, 'public-email-change:'.$request->ip());
        });

        RateLimiter::for('public.withdrawal_confirmations', function (Request $request) {
            return $this->limit(10, 60, 'public-withdrawal-confirmations:'.$request->ip());
        });

        RateLimiter::for('public.market', function (Request $request) {
            return $this->limit((int) config('dahab-listings.market_per_minute'), 60, 'public-market:'.$request->ip());
        });

        RateLimiter::for('public.gold_prices', function (Request $request) {
            return $this->limit((int) config('dahab-listings.gold_prices_per_minute'), 60, 'public-gold-prices:'.$request->ip());
        });

        $mfa = config('dahab-auth.rate_limits.staff_mfa');
        RateLimiter::for('auth.staff.mfa', function (Request $request) use ($mfa) {
            return [
                $this->limit($mfa['per_session_max'], $mfa['per_session_window'], 'staff-mfa-session:'.$this->identity($request, 'session_ref')),
                $this->limit($mfa['per_ip_max'], $mfa['per_ip_window'], 'staff-mfa-ip:'.$request->ip()),
            ];
        });

        // The new-device SMS code of a staff sign-in: the TOTP budget, per challenge and per IP.
        RateLimiter::for('auth.staff.device_code', function (Request $request) use ($mfa) {
            return [
                $this->limit($mfa['per_session_max'], $mfa['per_session_window'], 'staff-device-code:'.$this->identity($request, 'challenge_id')),
                $this->limit($mfa['per_ip_max'], $mfa['per_ip_window'], 'staff-device-code-ip:'.$request->ip()),
            ];
        });

        // Spec 021: the held device polls its approval (every 5 s); per ref and per IP. The ref is
        // hashed so the bucket key never holds it.
        $poll = config('dahab-auth.rate_limits.staff_device_approval');
        RateLimiter::for('auth.staff.device_approval', function (Request $request) use ($poll) {
            return [
                $this->limit($poll['per_ref_max'], $poll['per_ref_window'], 'staff-device-approval-ref:'.hash('sha256', $this->identity($request, 'approval_ref'))),
                $this->limit($poll['per_ip_max'], $poll['per_ip_window'], 'staff-device-approval-ip:'.$request->ip()),
            ];
        });

        $reset = config('dahab-auth.rate_limits.password_reset_request');
        RateLimiter::for('auth.password_reset.request', function (Request $request) use ($reset) {
            $identity = $this->identity($request, 'phone', $this->identity($request, 'email'));

            // Spec 020: a third bucket per device (the device id, else the IP).
            $device = $request->header('X-Device-Id');
            $device = is_string($device) && trim($device) !== '' ? mb_strtolower(trim($device)) : (string) $request->ip();

            return [
                $this->limit($reset['per_identity_max'], $reset['per_identity_window'], 'reset-id:'.$identity),
                $this->limit($reset['per_ip_max'], $reset['per_ip_window'], 'reset-ip:'.$request->ip()),
                $this->limit($reset['per_device_max'], $reset['per_device_window'], 'reset-device:'.$device),
            ];
        });

        // Spec 020: spending the customer's reset code (the per-code cap of 5 is the challenge's own).
        $resetConfirm = config('dahab-auth.rate_limits.password_reset_confirm');
        RateLimiter::for('auth.password_reset.confirm', function (Request $request) use ($resetConfirm) {
            return [
                $this->limit($resetConfirm['per_identity_max'], $resetConfirm['per_identity_window'], 'reset-confirm-id:'.$this->identity($request, 'phone')),
                $this->limit($resetConfirm['per_ip_max'], $resetConfirm['per_ip_window'], 'reset-confirm-ip:'.$request->ip()),
            ];
        });

        $staffResetConfirm = config('dahab-auth.rate_limits.staff_password_reset_confirm');
        RateLimiter::for('auth.staff.password_reset.confirm', function (Request $request) use ($staffResetConfirm) {
            return $this->limit($staffResetConfirm['per_ip_max'], $staffResetConfirm['per_ip_window'], 'staff-reset-confirm-ip:'.$request->ip());
        });

        $refresh = config('dahab-auth.rate_limits.refresh');
        RateLimiter::for('auth.refresh', function (Request $request) use ($refresh) {
            $token = $request->user()?->currentAccessToken();
            $key = $token?->family_id ?? $request->ip();

            return $this->limit($refresh['per_family_max'], $refresh['per_family_window'], 'refresh:'.$key);
        });

        RateLimiter::for('auth.otp.send', function (Request $request) {
            $phone = $this->identity($request, 'phone');
            $cooldown = (int) config('dahab-auth.otp.send_cooldown_seconds');
            $perHour = (int) config('dahab-auth.otp.max_sends_per_hour');

            return [
                $this->limit(1, max($cooldown, 1), 'otp-cooldown:'.$phone),
                Limit::perHour($perHour)->by('otp-hourly:'.$phone),
            ];
        });

        RateLimiter::for('auth.otp.verify', function (Request $request) {
            $challenge = $this->identity($request, 'challenge_id');
            $max = (int) config('dahab-auth.otp.max_verify_attempts');

            return Limit::perMinutes(5, $max)->by('otp-verify:'.$challenge);
        });
    }

    private function limit(int $max, int $windowSeconds, string $key): Limit
    {
        return new Limit($key, $max, $windowSeconds);
    }

    /**
     * An exhausted identity bucket means "this account is locked", which clients
     * tell apart (`account_locked`) from a plain per-IP throttle
     * (`too_many_requests`, rendered centrally in bootstrap/app.php). Attaching
     * the code to the limit keeps that decision out of URL matching.
     */
    private function lockout(Limit $limit): Limit
    {
        return $limit->response(
            fn (Request $request, array $headers) => throw AuthApiException::accountLocked($headers)
        );
    }

    /** Normalised identifier from the request body, else $fallback, else the caller's IP. */
    private function identity(Request $request, string $field, ?string $fallback = null): string
    {
        $value = $request->input($field);

        if (is_string($value) && trim($value) !== '') {
            return mb_strtolower(trim($value));
        }

        return $fallback ?? (string) $request->ip();
    }

    private function configurePasswordPolicy(): void
    {
        $min = (int) config('dahab-auth.password.min_length', 10);
        $checkPwned = (bool) config('dahab-auth.password.check_pwned', true);

        Password::defaults(function () use ($min, $checkPwned) {
            $rule = Password::min($min);

            return $checkPwned && ! app()->environment('testing')
                ? $rule->uncompromised()
                : $rule;
        });
    }
}
