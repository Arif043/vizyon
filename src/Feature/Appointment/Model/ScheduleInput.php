<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Validates weekly opening hours, dated exceptions and staff absences. */
final class ScheduleInput
{
    private const MAX_PER_DAY = 10;
    private const MAX_ABSENCE_DAYS = 366;

    /** Returns sorted [weekday, startMinute, endMinute] rows without overlaps. */
    public static function hours(mixed $input): array
    {
        $fields = FieldReader::from($input, ['revision', 'intervals']);
        $rows = $fields->raw('intervals');
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 7 * self::MAX_PER_DAY) $fields->fail('intervals', 'Bitte gültige Öffnungszeiten angeben.');
        $fields->done();
        $result = self::rows($fields, $rows);
        $fields->done();
        sort($result);
        self::overlaps($fields, $result);
        $fields->done();
        return $result;
    }

    private static function rows(FieldReader $fields, array $rows): array
    {
        $result = [];
        foreach ($rows as $index => $row) {
            $item = FieldReader::from($row, ['weekday', 'start', 'end']);
            $weekday = $item->int('weekday', 1, 7);
            [$start, $end] = self::period($item, $row['start'] ?? null, $row['end'] ?? null);
            if ($item->hasErrors()) $fields->fail("intervals.{$index}", 'Bitte Beginn vor Ende im Format HH:MM angeben.');
            else $result[] = [$weekday, $start, $end];
        }
        return $result;
    }

    /** Returns [day, kind, startMinute|null, endMinute|null, note]. */
    public static function override(mixed $input): array
    {
        $fields = FieldReader::from($input, ['date', 'kind', 'start', 'end', 'note']);
        $day = LocalTime::date($fields->raw('date'));
        if ($day === null) $fields->fail('date', 'Bitte ein gültiges Datum wählen.');
        $kind = $fields->raw('kind');
        if (!in_array($kind, [OpeningOverride::CLOSED, OpeningOverride::OPEN], true)) $fields->fail('kind', 'Bitte „geschlossen“ oder „zusätzlich geöffnet“ wählen.');
        $whole = $kind === OpeningOverride::CLOSED && $fields->raw('start') === null && $fields->raw('end') === null;
        [$start, $end] = $whole ? [null, null] : self::period($fields, $fields->raw('start'), $fields->raw('end'));
        $note = $fields->text('note', 0, 120);
        $fields->done();
        return [$day, $kind, $start, $end, $note];
    }

    /** Returns [startsAt, endsAt, note] as local wall-clock moments. */
    public static function absence(mixed $input): array
    {
        $fields = FieldReader::from($input, ['start', 'end', 'note']);
        $start = LocalTime::moment($fields->raw('start')); $end = LocalTime::moment($fields->raw('end'));
        if ($start === null) $fields->fail('start', 'Bitte Datum und Uhrzeit angeben.');
        if ($end === null) $fields->fail('end', 'Bitte Datum und Uhrzeit angeben.');
        if ($start !== null && $end !== null && $end <= $start) $fields->fail('end', 'Das Ende muss nach dem Beginn liegen.');
        if ($start !== null && $end !== null && $start->modify('+' . self::MAX_ABSENCE_DAYS . ' days') < $end) $fields->fail('end', 'Eine Abwesenheit dauert höchstens ein Jahr.');
        $note = $fields->text('note', 0, 120);
        $fields->done();
        return [$start, $end, $note];
    }

    /** Reads a start and end clock time; the end must be after the start. */
    private static function period(FieldReader $fields, mixed $start, mixed $end): array
    {
        $from = LocalTime::minutes($start); $until = LocalTime::minutes($end, true);
        if ($from === null) $fields->fail('start', 'Bitte eine Uhrzeit im Format HH:MM angeben.');
        if ($until === null) $fields->fail('end', 'Bitte eine Uhrzeit im Format HH:MM angeben.');
        if ($from !== null && $until !== null && $until <= $from) $fields->fail('end', 'Das Ende muss nach dem Beginn liegen.');
        return [$from ?? 0, $until ?? 0];
    }

    private static function overlaps(FieldReader $fields, array $rows): void
    {
        $count = [];
        foreach ($rows as $index => [$weekday, $start]) {
            $count[$weekday] = ($count[$weekday] ?? 0) + 1;
            if ($count[$weekday] > self::MAX_PER_DAY) $fields->fail("weekday.{$weekday}", 'Höchstens 10 Zeiträume pro Tag.');
            $previous = $rows[$index - 1] ?? null;
            if ($previous !== null && $previous[0] === $weekday && $previous[2] > $start) $fields->fail("weekday.{$weekday}", 'Die Zeiträume dieses Tages überschneiden sich.');
        }
    }
}
