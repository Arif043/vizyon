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

    /** Expects the address resolved by ClientAddress; IPv6 clients share one budget per /64 network. */
    public function consume(string $address): void
    {
        try {
            $this->limiter->consume('comments:' . \Vizyon\Shared\Http\ClientAddress::normalize($address));
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'comment_rate_limit', 'Zu viele Kommentare in kurzer Zeit. Bitte eine Minute warten und erneut versuchen.');
        }
    }
}
