<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use Vizyon\Feature\Mail\Model\MailMessage;

/** Validates a staff form; referenced types and users are resolved by the service. */
final class StaffInput
{
    /** Returns name, email, active, dailyLimit, typeIds and userId. */
    public static function read(mixed $input): array
    {
        $fields = FieldReader::from($input, ['version', 'name', 'email', 'active', 'dailyLimit', 'typeIds', 'userId']);
        $values = ['name' => $fields->text('name', 2, 100), 'email' => $fields->text('email', 3, 254)];
        if ($values['email'] !== '' && !MailMessage::isAddress($values['email'])) $fields->fail('email', 'Bitte eine gültige E-Mail-Adresse eingeben.');
        $values['active'] = $fields->bool('active');
        $values['dailyLimit'] = $fields->int('dailyLimit', 1, 100, true);
        $values['typeIds'] = self::ids($fields, 'typeIds');
        $values['userId'] = $fields->int('userId', 1, PHP_INT_MAX, true);
        $fields->done();
        return $values;
    }

    private static function ids(FieldReader $fields, string $key): array
    {
        $ids = $fields->raw($key);
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > 100) { $fields->fail($key, 'Bitte gültige Terminarten auswählen.'); return []; }
        foreach ($ids as $id) if (!is_int($id) || $id < 1) { $fields->fail($key, 'Bitte gültige Terminarten auswählen.'); return []; }
        return array_values(array_unique($ids));
    }
}
