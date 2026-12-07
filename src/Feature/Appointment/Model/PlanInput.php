<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Validates new weekly slots and blocked dates; whether a slot fits into the plan is checked by WeeklyPlan. */
final class PlanInput
{
    /** Returns [weekday, startMinute, typeId]. */
    public static function slot(mixed $input): array
    {
        $fields = FieldReader::from($input, ['weekday', 'start', 'typeId']);
        $weekday = $fields->int('weekday', 1, 7);
        $start = LocalTime::minutes($fields->raw('start'));
        if ($start === null) $fields->fail('start', 'Bitte eine Uhrzeit im Format HH:MM angeben.');
        $type = $fields->int('typeId', 1, PHP_INT_MAX);
        $fields->done();
        return [$weekday, $start ?? 0, $type];
    }

    /** Returns [day, slotId|null, note]; a missing slot id blocks the whole day. */
    public static function closure(mixed $input): array
    {
        $fields = FieldReader::from($input, ['date', 'slotId', 'note']);
        $day = LocalTime::date($fields->raw('date'));
        if ($day === null) $fields->fail('date', 'Bitte ein gültiges Datum wählen.');
        $slot = $fields->int('slotId', 1, PHP_INT_MAX, true);
        $note = $fields->text('note', 0, 120);
        $fields->done();
        return [$day, $slot, $note];
    }
}
