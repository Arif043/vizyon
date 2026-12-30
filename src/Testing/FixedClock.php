<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/** A clock that only moves when the test says so; pass closure() to a service's `?Closure $clock`. */
final class FixedClock
{
    private DateTimeImmutable $now;

    /** Text without zone is read as UTC. */
    public function __construct(DateTimeImmutable|string $now = '2026-01-01 00:00:00')
    {
        $this->set($now);
    }

    /** Jumps to another instant. */
    public function set(DateTimeImmutable|string $now): void
    {
        $this->now = is_string($now) ? new DateTimeImmutable($now, new DateTimeZone('UTC')) : $now;
    }

    /** Moves by a relative text such as "+2 minutes" or by an interval. */
    public function advance(string|DateInterval $step): void
    {
        $this->now = is_string($step) ? $this->now->modify($step) : $this->now->add($step);
    }

    /** The current instant of this clock. */
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    /** Same as now(), for code that accepts any callable. */
    public function __invoke(): DateTimeImmutable
    {
        return $this->now;
    }

    /** @return Closure(): DateTimeImmutable Follows later set() and advance() calls. */
    public function closure(): Closure
    {
        return fn (): DateTimeImmutable => $this->now;
    }

    /** @return Closure(): int Unix time, for services such as PreviewStore. */
    public function timestamps(): Closure
    {
        return fn (): int => $this->now->getTimestamp();
    }
}
