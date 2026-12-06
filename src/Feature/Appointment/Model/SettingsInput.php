<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Validates the settings form: every rule is a whole number in its range. */
final class SettingsInput
{
    /** Returns the rules or throws 422 with all field errors. */
    public static function read(mixed $input): array
    {
        $fields = FieldReader::from($input, ['version', ...array_keys(BookingPolicy::RULES)]);
        $values = [];
        foreach (BookingPolicy::RULES as $key => [, $minimum, $maximum]) $values[$key] = $fields->int($key, $minimum, $maximum);
        $fields->done();
        return $values;
    }
}
