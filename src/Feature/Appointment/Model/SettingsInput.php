<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use Vizyon\Feature\Mail\Model\MailMessage;

/** Validates the settings form: every rule is a whole number in its range, the notification address is optional. */
final class SettingsInput
{
    /** Returns the rules or throws 422 with all field errors. */
    public static function read(mixed $input): array
    {
        $fields = FieldReader::from($input, ['version', 'notifyEmail', ...array_keys(BookingPolicy::RULES)]);
        $values = [];
        foreach (BookingPolicy::RULES as $key => [, $minimum, $maximum]) $values[$key] = $fields->int($key, $minimum, $maximum);
        $values['notifyEmail'] = $fields->text('notifyEmail', 0, 254);
        if ($values['notifyEmail'] !== '' && !MailMessage::isAddress($values['notifyEmail'])) $fields->fail('notifyEmail', 'Bitte eine gültige E-Mail-Adresse eingeben.');
        $fields->done();
        return $values;
    }
}
