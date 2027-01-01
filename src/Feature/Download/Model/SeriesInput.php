<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * Validates the optional follow-up series of a download offer: references to reusable e-mails sent on fixed days after
 * the address was confirmed, only to contacts who agreed to further e-mails.
 */
final class SeriesInput
{
    /** Most e-mails of one series and the latest day. */
    public const MAILS = 10;
    public const LAST_DAY = 90;

    /** Returns the clean series or notes errors under "series.<field>" and "series.mails.<index>.<field>". */
    public static function read(mixed $input, array &$errors): array
    {
        if (!is_array($input) || !is_bool($input['enabled'] ?? null)) { $errors['series.enabled'] = 'Bitte Ja oder Nein wählen.'; return self::empty(); }
        $mails = $input['mails'] ?? [];
        if (!is_array($mails) || !array_is_list($mails) || count($mails) > self::MAILS) {
            $errors['series.mails'] = 'Höchstens ' . self::MAILS . ' E-Mails.'; $mails = [];
        }
        $series = ['enabled' => $input['enabled'], 'stopOnBooking' => ($input['stopOnBooking'] ?? true) !== false, 'mails' => []];
        foreach ($mails as $index => $mail) $series['mails'][] = self::mail($mail, $index, $series['mails'], $errors);
        if ($series['enabled'] && $series['mails'] === [] && !isset($errors['series.mails'])) $errors['series.mails'] = 'Bitte mindestens eine E-Mail anlegen.';
        return $series;
    }

    /** The series of an offer that has none yet. */
    public static function empty(): array
    {
        return ['enabled' => false, 'stopOnBooking' => true, 'mails' => []];
    }

    /** The series that is sent: switched on and with at least one e-mail, or null. */
    public static function active(?array $series): ?array
    {
        return $series !== null && ($series['enabled'] ?? false) && ($series['mails'] ?? []) !== [] ? $series : null;
    }

    /** One e-mail: its day after the confirmation (later than the one before) and the id of a reusable e-mail. */
    private static function mail(mixed $mail, int $index, array $earlier, array &$errors): array
    {
        $key = "series.mails.$index"; $mail = is_array($mail) ? $mail : [];
        $day = $mail['day'] ?? null; $previous = $earlier === [] ? -1 : $earlier[count($earlier) - 1]['day'];
        if (!is_int($day) || $day < 0 || $day > self::LAST_DAY) { $errors["$key.day"] = 'Bitte einen Tag von 0 bis ' . self::LAST_DAY . ' eingeben.'; $day = 0; }
        elseif ($day <= $previous) $errors["$key.day"] = 'Der Tag muss nach dem der E-Mail davor liegen.';
        $email = $mail['email'] ?? null;
        if (!is_string($email) || preg_match('/\A[a-f0-9]{32}\z/', $email) !== 1) { $errors["$key.email"] = 'Bitte eine E-Mail wählen.'; $email = ''; }
        return ['day' => $day, 'email' => $email];
    }
}
