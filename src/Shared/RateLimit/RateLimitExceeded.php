<?php

declare(strict_types=1);

namespace Vizyon\Shared\RateLimit;

use RuntimeException;

/** Signals that the configured attempt budget for a key is exhausted. */
final class RateLimitExceeded extends RuntimeException
{
}
