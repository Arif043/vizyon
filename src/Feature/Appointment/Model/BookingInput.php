<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use Vizyon\Feature\Mail\Model\MailMessage;

/** Validates a visitor's booking form; whether the slot is free is decided in the transaction. */
final class BookingInput
{
    private const KEYS = ['service', 'start', 'name', 'email', 'phone', 'message', 'privacy', 'website', 'locale', 'requestId'];

    /** Returns service, start, contact fields, locale, requestId and whether the hidden bot field was filled. */
    public static function read(mixed $input, array $locales, string $defaultLocale): array
    {
        $fields = FieldReader::from($input, self::KEYS);
        $values = ['service' => $fields->int('service', 1, PHP_INT_MAX), 'start' => (string) $fields->raw('start'),
            'name' => $fields->text('name', 2, 100), 'email' => $fields->text('email', 3, 254),
            'phone' => $fields->text('phone', 0, 40), 'message' => $fields->text('message', 0, 2000, true)];
        if (LocalTime::moment($values['start']) === null) $fields->fail('start', 'Bitte ein Zeitfenster auswählen.');
        if ($values['email'] !== '' && !MailMessage::isAddress($values['email'])) $fields->fail('email', 'Bitte eine gültige E-Mail-Adresse eingeben.');
        if (preg_match('/\A[0-9 +()\/.-]*\z/', $values['phone']) !== 1) $fields->fail('phone', 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.');
        if ($fields->raw('privacy') !== true) $fields->fail('privacy', 'Bitte den Datenschutzhinweis bestätigen.');
        $locale = $fields->raw('locale');
        $values['locale'] = is_string($locale) && in_array($locale, $locales, true) ? $locale : $defaultLocale;
        $request = $fields->raw('requestId');
        if ($request !== null && (!is_string($request) || preg_match('/\A[a-f0-9]{32}\z/', $request) !== 1)) $fields->fail('requestId', 'Bitte die Seite neu laden.');
        $values['requestId'] = $request;
        $values['bot'] = $fields->raw('website') !== null && $fields->raw('website') !== '';
        $fields->done();
        return $values;
    }
}
