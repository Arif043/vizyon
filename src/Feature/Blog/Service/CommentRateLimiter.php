<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** Uses a separate private per-IP budget; comments never consume login attempts. */
final class CommentRateLimiter
{
    private RateLimiter $limiter;

    /** Reuses the existing atomic ten-per-minute limiter with isolated storage. */
    public function __construct(string $directory)
    {
        $this->limiter = new RateLimiter($directory, 10);
    }

    /** Trusts only the webserver address, never caller-supplied forwarding headers. */
    public function consume(string $address): void
    {
        $address = filter_var($address, FILTER_VALIDATE_IP) ? $address : 'unknown';
        try {
            $this->limiter->consume('comments:' . $address);
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'comment_rate_limit', 'Zu viele Kommentare in kurzer Zeit. Bitte eine Minute warten und erneut versuchen.');
        }
    }
}
