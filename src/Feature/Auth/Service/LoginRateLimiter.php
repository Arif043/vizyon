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
    public function __construct(string $directory, int $limit = 10)
    {
        $this->limiter = new RateLimiter($directory, $limit);
    }

    /** Consumes an attempt for the key supplied by authentication middleware. */
    public function consume(string $key): void
    {
        try {
            $this->limiter->consume($key);
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'auth_rate_limit', 'Zu viele Versuche. Bitte später erneut versuchen.');
        }
    }
}
