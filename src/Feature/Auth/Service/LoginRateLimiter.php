<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** Applies the authentication attempt budget and translates exhaustion to an API error. */
final class LoginRateLimiter
{
    private RateLimiter $limiter;

    /** Uses a private directory and defaults to ten attempts per key and minute. */
    public function __construct(string $directory, private int $limit = 10)
    {
        $this->limiter = new RateLimiter($directory, $limit);
    }

    /** Consumes an attempt for the key supplied by authentication middleware. */
    public function consume(string $key): void
    {
        $this->attempt($key, $this->limit);
    }

    /**
     * Bounds guesses against one account across all addresses. The budget is twice the per-address
     * one, so a single address exhausts its own budget before it can lock the account for others.
     */
    public function consumeAccount(string $username): void
    {
        $this->attempt('account:' . $username, $this->limit * 2);
    }

    private function attempt(string $key, int $limit): void
    {
        try {
            $this->limiter->consume($key, $limit);
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'auth_rate_limit', 'Zu viele Versuche. Bitte später erneut versuchen.');
        }
    }
}
