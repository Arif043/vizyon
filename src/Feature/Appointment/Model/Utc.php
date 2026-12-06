<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;

/** Stored instants are UTC wall times; Doctrine reads them in PHP's default zone, so they are reinterpreted here. */
final class Utc
{
    /** Returns the current instant in UTC. */
    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::zone());
    }

    /** Reads a stored value as UTC, whatever zone Doctrine attached to it. */
    public static function of(DateTimeImmutable $value): DateTimeImmutable
    {
        return $value->getTimezone()->getName() === 'UTC' ? $value : new DateTimeImmutable($value->format('Y-m-d H:i:s'), self::zone());
    }

    /** Returns the UTC zone. */
    public static function zone(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }
}
