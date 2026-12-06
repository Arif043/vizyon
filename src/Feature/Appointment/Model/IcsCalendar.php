<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** Builds one RFC 5545 event; PUBLISH adds it to a calendar, CANCEL removes it by the same UID. */
final class IcsCalendar
{
    /** @param array{uid: string, sequence: int, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, summary: string, location: string, description: string, organizer: ?string} $event */
    public static function event(string $method, array $event, DateTimeImmutable $stamp): string
    {
        $time = static fn (DateTimeImmutable $value): string => Utc::of($value)->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Vizyon//Appointments//DE', 'CALSCALE:GREGORIAN', 'METHOD:' . $method,
            'BEGIN:VEVENT', 'UID:' . $event['uid'], 'SEQUENCE:' . $event['sequence'], 'DTSTAMP:' . $time($stamp),
            'DTSTART:' . $time($event['startsAt']), 'DTEND:' . $time($event['endsAt']), 'SUMMARY:' . self::escape($event['summary']),
            'STATUS:' . ($method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED')];
        if ($event['location'] !== '') $lines[] = 'LOCATION:' . self::escape($event['location']);
        if ($event['description'] !== '') $lines[] = 'DESCRIPTION:' . self::escape($event['description']);
        if ($event['organizer'] !== null) $lines[] = 'ORGANIZER:mailto:' . $event['organizer'];
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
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
