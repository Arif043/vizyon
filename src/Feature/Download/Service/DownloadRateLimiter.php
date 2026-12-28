<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Vizyon\Shared\Http\{ApiException, ClientAddress};
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** Hourly budgets for download requests per network address and per e-mail address, so the form cannot flood inboxes. */
final class DownloadRateLimiter
{
    /** Requests per address and hour. */
    public const PER_ADDRESS = 20;
    /** Confirmation e-mails per recipient and hour. */
    public const PER_EMAIL = 3;
    /** Counted form views per address and hour; more are answered but not counted. */
    public const VIEWS = 120;
    private RateLimiter $limiter;

    /** Counters are hashed files in a private directory, never stored with the contacts. */
    public function __construct(string $directory)
    {
        $this->limiter = new RateLimiter($directory, self::PER_ADDRESS, 3600);
    }

    /** Counts one attempt of a client; IPv6 clients share one budget per /64 network. */
    public function address(string $address): void
    {
        $this->consume('downloads:' . ClientAddress::normalize($address), self::PER_ADDRESS);
    }

    /** True while a client's form views still count for the funnel; never an error, a view is not worth one. */
    public function view(string $address): bool
    {
        try { $this->limiter->consume('download-views:' . ClientAddress::normalize($address), self::VIEWS); return true; }
        catch (RateLimitExceeded) { return false; }
    }
    /** Counts one e-mail to a recipient. */
    public function recipient(string $email): void
    {
        $this->consume('downloads-mail:' . $email, self::PER_EMAIL);
    }

    private function consume(string $key, int $limit): void
    {
        try {
            $this->limiter->consume($key, $limit);
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'download_rate_limit', 'Zu viele Anfragen. Bitte später erneut versuchen.');
        }
    }
}
