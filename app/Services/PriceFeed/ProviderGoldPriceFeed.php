<?php

namespace App\Services\PriceFeed;

use App\Contracts\GoldPriceFeed;
use App\Support\Pricing\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads the gold price provider with the two calls the previous platform
 * made (Technical Spec Part 4 §1.2): sign in for a bearer token, then read
 * the Egyptian 24K price. Credentials come from config (the environment)
 * only. The token is cached; a 401 signs in once more.
 *
 * The provider names its two figures the other way round from ours (owner's
 * decision, 2026-12-01): its `askPrice` is the lower one, the price it buys
 * at (our bid, what sellers get), and its `bidPrice` the higher one, the price
 * it sells at (our ask, what buyers pay).
 */
final class ProviderGoldPriceFeed implements GoldPriceFeed
{
    private const TOKEN_CACHE_KEY = 'gold_feed.access_token';

    private const TOKEN_TTL_SECONDS = 600;

    private const PRICE_PATH = '/v1/datafeed/METAL_PRICE_TYPE_EGY/xau/price';

    public function fetch(): GoldQuote
    {
        $response = $this->priceCall($this->token());

        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->priceCall($this->token());
        }

        if (! $response->successful()) {
            throw GoldFeedException::http('price', $response->status(), $response->body());
        }

        return self::quote($response);
    }

    private function token(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () {
            $response = $this->send(fn () => Http::timeout($this->config('timeout'))
                ->acceptJson()
                ->post($this->config('base_url').'/v1/auth', [
                    'username' => $this->config('username'),
                    'password' => $this->config('password'),
                ]));

            if (! $response->successful()) {
                throw GoldFeedException::signInRefused($response->status(), $this->masked($response->body()));
            }

            // The provider sends its JSON object encoded a second time, as a JSON string.
            $body = $response->json();
            if (is_string($body)) {
                $body = json_decode($body, true);
            }
            $token = is_array($body) ? ($body['access_token'] ?? null) : null;

            return is_string($token) && $token !== '' ? $token : throw GoldFeedException::unusable('the sign-in returned no access_token', $this->masked($response->body()));
        });
    }

    private function priceCall(string $token): Response
    {
        return $this->send(fn () => Http::timeout($this->config('timeout'))
            ->acceptJson()
            ->withToken($token)
            ->get($this->config('base_url').self::PRICE_PATH));
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException $e) {
            throw GoldFeedException::unreachable($e->getMessage());
        }
    }

    /** A sign-in answer as it may be shown: the configured username and password masked. */
    private function masked(string $answer): string
    {
        $secrets = array_filter([(string) $this->config('username'), (string) $this->config('password')], fn ($s) => $s !== '');

        return $secrets === [] ? $answer : str_replace($secrets, '***', $answer);
    }

    private static function quote(Response $response): GoldQuote
    {
        $body = $response->json();
        if (is_string($body)) {
            $body = json_decode($body, true);
        }
        $answer = $response->body();

        // Swapped on purpose: see the class comment.
        $bid = self::number($body, 'askPrice', $answer);
        $ask = self::number($body, 'bidPrice', $answer);

        if (Money::cmp($bid, '0') <= 0) {
            throw GoldFeedException::unusable("askPrice must be above zero (askPrice {$bid}, bidPrice {$ask})", $answer);
        }
        if (Money::cmp($ask, $bid) < 0) {
            throw GoldFeedException::unusable("bidPrice is below askPrice (bidPrice {$ask}, askPrice {$bid})", $answer);
        }

        return new GoldQuote(Money::round4($bid), Money::round4($ask));
    }

    private static function number(mixed $body, string $field, string $answer): string
    {
        $value = is_array($body) ? ($body[$field] ?? null) : null;

        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw GoldFeedException::unusable("{$field} is missing or not a number", $answer);
        }

        // A float's shortest round-trip form keeps the provider's decimals.
        return is_float($value) ? rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.') : (string) $value;
    }

    private function config(string $key): mixed
    {
        return config('services.gold_feed.'.$key);
    }
}
