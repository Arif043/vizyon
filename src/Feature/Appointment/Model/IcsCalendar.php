<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** Builds RFC 5545 calendars: one event for e-mails (PUBLISH adds, CANCEL removes by UID) or a feed to subscribe to. */
final class IcsCalendar
{
    /** @param array{uid: string, sequence: int, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, summary: string, location: string, description: string, organizer: ?string} $event */
    public static function event(string $method, array $event, DateTimeImmutable $stamp): string
    {
        return self::calendar(['METHOD:' . $method], [self::lines($event, $method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED', $stamp)]);
    }

    /** Builds a subscribable calendar with a name and many confirmed events; clients replace their copy on every refresh. */
    public static function feed(string $name, array $events, DateTimeImmutable $stamp): string
    {
        $head = ['METHOD:PUBLISH', 'X-WR-CALNAME:' . self::escape($name), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        return self::calendar($head, array_map(static fn (array $event): array => self::lines($event, 'CONFIRMED', $stamp), $events));
    }

    private static function calendar(array $head, array $events): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Vizyon//Appointments//DE', 'CALSCALE:GREGORIAN', ...$head];
        foreach ($events as $event) array_push($lines, ...$event);
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function lines(array $event, string $status, DateTimeImmutable $stamp): array
    {
        $time = static fn (DateTimeImmutable $value): string => Utc::of($value)->format('Ymd\THis\Z');
        $lines = ['BEGIN:VEVENT', 'UID:' . $event['uid'], 'SEQUENCE:' . $event['sequence'], 'DTSTAMP:' . $time($stamp),
            'DTSTART:' . $time($event['startsAt']), 'DTEND:' . $time($event['endsAt']), 'SUMMARY:' . self::escape($event['summary']), 'STATUS:' . $status];
        if ($event['location'] !== '') $lines[] = 'LOCATION:' . self::escape($event['location']);
        if ($event['description'] !== '') $lines[] = 'DESCRIPTION:' . self::escape($event['description']);
        if ($event['organizer'] !== null) $lines[] = 'ORGANIZER:mailto:' . $event['organizer'];
        $lines[] = 'END:VEVENT';
        return $lines;
    }

    /** Escapes backslashes, separators and line breaks in a text value. */
    public static function escape(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', '\\n'], $text);
    }

    /** Folds lines longer than 75 octets without splitting a UTF-8 character. */
    public static function fold(string $line): string
    {
        $parts = []; $current = '';
        foreach (mb_str_split($line) as $character) {
            if (strlen($current) + strlen($character) > ($parts === [] ? 75 : 74)) { $parts[] = $current; $current = ''; }
            $current .= $character;
        }
        $parts[] = $current;
        return implode("\r\n ", $parts);
    }
}
