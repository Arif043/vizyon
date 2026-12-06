<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Vizyon\Feature\Appointment\Model\BookingPolicy;
use Vizyon\Shared\Http\{ApiException, ClientAddress};
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** A separate hourly per-IP budget for booking attempts; counters are hashed files, never stored with bookings. */
final class BookingRateLimiter
{
    private RateLimiter $limiter;

    /** Allows BookingPolicy::ATTEMPTS_PER_HOUR attempts per address and hour. */
    public function __construct(string $directory)
    {
        $this->limiter = new RateLimiter($directory, BookingPolicy::ATTEMPTS_PER_HOUR, 3600);
    }

    /** Expects the address resolved by ClientAddress; IPv6 clients share one budget per /64 network. */
    public function consume(string $address): void
    {
        try {
            $this->limiter->consume('bookings:' . ClientAddress::normalize($address));
        } catch (RateLimitExceeded) {
            throw new ApiException(429, 'appointment_rate_limit', 'Zu viele Buchungsversuche. Bitte später erneut versuchen.');
        }
    }
}
