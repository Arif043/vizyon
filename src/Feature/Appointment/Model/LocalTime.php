<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** Strict parsing of local clock times, dates and wall-clock moments; all return null on invalid input. */
final class LocalTime
{
    /** Format of a local moment in the API, e.g. 2026-12-24T09:30. */
    public const MOMENT = 'Y-m-d\TH:i';

    /** Converts "HH:MM" to minutes after midnight; "24:00" only as an end. */
    public static function minutes(mixed $value, bool $end = false): ?int
    {
        if (!is_string($value)) return null;
        if ($end && $value === '24:00') return 1440;
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $value, $match) !== 1) return null;
        return (int) $match[1] * 60 + (int) $match[2];
    }

    /** Converts minutes after midnight back to "HH:MM". */
    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** Parses an existing calendar date "YYYY-MM-DD" between 2000 and 2199. */
    public static function date(mixed $value): ?DateTimeImmutable
    {
        return self::parse($value, '!Y-m-d', '/\A2[01]\d\d-\d\d-\d\d\z/');
    }

    /** Parses a local moment "YYYY-MM-DDTHH:MM" between 2000 and 2199. */
    public static function moment(mixed $value): ?DateTimeImmutable
    {
        return self::parse($value, '!' . self::MOMENT, '/\A2[01]\d\d-\d\d-\d\dT\d\d:\d\d\z/');
    }

    private static function parse(mixed $value, string $format, string $pattern): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match($pattern, $value) !== 1) return null;
        $parsed = DateTimeImmutable::createFromFormat($format, $value);
        return $parsed !== false && $parsed->format(ltrim($format, '!')) === $value ? $parsed : null;
    }
}
