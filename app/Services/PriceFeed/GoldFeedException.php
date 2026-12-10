<?php

namespace App\Services\PriceFeed;

use RuntimeException;

/**
 * A failed reading. The message says what went wrong and, when the provider
 * answered, what it answered (cut to 300 characters), so the failure can be
 * read from the Dashboard, the log or Sentry without calling the provider.
 * A sign-in answer has the configured username and password masked; the
 * price answer carries prices only. `kind` groups failures for reporting.
 */
final class GoldFeedException extends RuntimeException
{
    public const ANSWER_LIMIT = 300;

    private function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }

    public static function unreachable(string $detail = ''): self
    {
        return new self('unreachable', 'The provider is unreachable (connection error or timeout)'.($detail !== '' ? ": {$detail}" : '').'.');
    }

    public static function signInRefused(int $status, string $answer = ''): self
    {
        return new self('sign_in', "The provider refused the sign-in (HTTP {$status}).".self::answer($answer));
    }

    public static function http(string $step, int $status, string $answer = ''): self
    {
        return new self("http_{$step}", "The provider answered HTTP {$status} to the {$step} call.".self::answer($answer));
    }

    public static function unusable(string $reason, string $answer = ''): self
    {
        return new self('unusable', "The provider's answer is unusable: {$reason}.".self::answer($answer));
    }

    private static function answer(string $answer): string
    {
        $answer = trim(preg_replace('/\s+/', ' ', $answer) ?? '');

        if ($answer === '') {
            return ' The answer was empty.';
        }

        return ' Answer: '.(mb_strlen($answer) > self::ANSWER_LIMIT ? mb_substr($answer, 0, self::ANSWER_LIMIT).'…' : $answer);
    }
}
