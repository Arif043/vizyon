<?php

declare(strict_types=1);

namespace Vizyon\Api;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Formats CMS timestamps for display using "Sprache und Darstellung": the website timezone,
 * date format and time format. The CMS stores instants in UTC; only the display converts.
 * Pure calendar dates (`2026-10-09`) are never shifted between timezones.
 */
final readonly class Dates
{
    private const DATES = ['day_month_year' => 'd.m.Y', 'iso' => 'Y-m-d', 'month_day_year' => 'm/d/Y'];
    private const TIMES = ['24h' => 'H:i', '12h' => 'g:i A'];
    private const CALENDAR_DATE = '/\A\d{4}-\d{2}-\d{2}\z/D';
    private const INSTANT = '/\A\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/';

    /** Unset or unknown choices fall back to UTC, ISO dates and 24-hour times. */
    public function __construct(private DateTimeZone $timezone, private string $dateFormat, private string $timeFormat) {}

    /** Builds the formatter from `$general['presentation']` (website view or CmsReader::general()). */
    public static function fromPresentation(array $presentation): self
    {
        $zone = $presentation['timezone'] ?? null;
        $valid = is_string($zone) && in_array($zone, DateTimeZone::listIdentifiers(), true);
        return new self(new DateTimeZone($valid ? $zone : 'UTC'),
            self::DATES[$presentation['dateFormat'] ?? ''] ?? self::DATES['iso'],
            self::TIMES[$presentation['timeFormat'] ?? ''] ?? self::TIMES['24h']);
    }

    /** Date only, e.g. `09.10.2026`; null for empty or unreadable values. */
    public function date(DateTimeInterface|string|null $value): ?string
    {
        if (is_string($value) && preg_match(self::CALENDAR_DATE, $value)) {
            $calendar = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $calendar === false || $calendar->format('Y-m-d') !== $value ? null : $calendar->format($this->dateFormat);
        }
        return $this->local($value)?->format($this->dateFormat);
    }

    /** Time only in the website timezone, e.g. `14:30` or `2:30 PM`. */
    public function time(DateTimeInterface|string|null $value): ?string { return $this->local($value)?->format($this->timeFormat); }

    /** Date and time in the website timezone, e.g. `09.10.2026, 14:30`. */
    public function dateTime(DateTimeInterface|string|null $value): ?string
    {
        $local = $this->local($value);
        return $local?->format($this->dateFormat . ', ' . $this->timeFormat);
    }

    /** Machine-readable instant for `<time datetime="…">`, always with offset. */
    public function iso(DateTimeInterface|string|null $value): ?string { return $this->local($value)?->format(DATE_ATOM); }

    private function local(DateTimeInterface|string|null $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) return DateTimeImmutable::createFromInterface($value)->setTimezone($this->timezone);
        if ($value === null || !preg_match(self::INSTANT, $value)) return null; // no relative words like "tomorrow"
        try { return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone($this->timezone); }
        catch (\Exception) { return null; }
    }
}
