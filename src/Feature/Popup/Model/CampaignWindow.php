<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Model;

use DateTimeImmutable;
use DateTimeZone;
use Vizyon\Shared\Http\ApiException;

/** UTC instants use inclusive starts and exclusive ends, independent of server timezone. */
final class CampaignWindow
{
    /** Requires explicit UTC/offset input and rejects normalized impossible calendar dates. */
    public static function instant(mixed $value, string $field): ?DateTimeImmutable
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-](?:0\d|1[0-4]):[0-5]\d)\z/', $value)) self::fail($field, 'Bitte Datum und Uhrzeit mit gültiger Zeitzone angeben.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))) self::fail($field, 'Bitte ein gültiges Datum angeben.');
        $date = $date->setTimezone(new DateTimeZone('UTC'));
        if ($date->format('Y') < '1970' || $date->format('Y') > '9998') self::fail($field, 'Bitte ein gültiges UTC-Datum zwischen 1970 und 9998 angeben.');
        return $date;
    }
    /** Empty boundaries mean immediate beginning or no scheduled end. */
    public static function check(?DateTimeImmutable $start, ?DateTimeImmutable $end): void
    {
        if ($start && $end && $end <= $start) self::fail('endsAt', 'Das Ende muss nach dem Beginn liegen.');
    }
    /** Computes the current public state without a cron-driven database mutation. */
    public static function status(?array $publication, DateTimeImmutable $now): string
    {
        if ($publication === null) return 'draft';
        if ($publication['endsAt'] !== null && new DateTimeImmutable($publication['endsAt']) <= $now) return 'expired';
        if ($publication['startsAt'] !== null && new DateTimeImmutable($publication['startsAt']) > $now) return 'scheduled';
        return 'active';
    }
    private static function fail(string $field, string $message): never { throw new ApiException(422, 'invalid_campaign', 'Bitte die Kampagneneinstellungen prüfen.', [$field => $message]); }
}
