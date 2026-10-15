<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Shared\Http\ApiException;

/** Uses a separate private per-IP budget; comments never consume login attempts. */
final class CommentRateLimiter
{
    /** Reuses the existing atomic ten-per-minute limiter with isolated storage. */
    public function __construct(private string $directory) {}
    /** Trusts only the webserver address, never caller-supplied forwarding headers. */
    public function consume(string $address): void
    {
        $address = filter_var($address, FILTER_VALIDATE_IP) ? $address : 'unknown';
        try { (new LoginRateLimiter($this->directory))->consume('comments:' . $address); }
        catch (ApiException $error) {
            if ($error->status !== 429) throw $error;
            throw new ApiException(429, 'comment_rate_limit', 'Zu viele Kommentare in kurzer Zeit. Bitte eine Minute warten und erneut versuchen.');
        }
    }
}
