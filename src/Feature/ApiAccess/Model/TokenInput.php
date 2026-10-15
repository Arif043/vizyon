<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Model;

use DateTimeImmutable;
use DateTimeZone;
use Vizyon\Shared\Http\ApiException;

/** Validates a descriptive name and a bounded explicit publication-independent lifetime. */
final class TokenInput
{
    /** Defaults to 90 days; accepts only future instants with an explicit timezone. */
    public static function read(mixed $input, DateTimeImmutable $now): array
    {
        if (!is_array($input) || array_diff(array_keys($input), ['name', 'expiresAt'])) self::fail('name', 'Bitte Name und optionales Ablaufdatum angeben.');
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if (!preg_match('/\A[^\p{C}]{1,100}\z/u', $name)) self::fail('name', 'Bitte einen Namen mit maximal 100 Zeichen angeben.');
        $expires = $now->modify('+90 days');
        if (array_key_exists('expiresAt', $input)) $expires = self::instant($input['expiresAt']);
        if ($expires <= $now || $expires > $now->modify('+366 days')) self::fail('expiresAt', 'Das Ablaufdatum muss in der Zukunft und innerhalb eines Jahres liegen.');
        return [$name, $expires];
    }
    private static function instant(mixed $value): DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/', $value)) self::fail('expiresAt', 'Bitte ein gültiges Datum mit Zeitzone angeben.');
        try { $date = new DateTimeImmutable($value); }
        catch (\Exception) { self::fail('expiresAt', 'Das Ablaufdatum ist ungültig.'); }
        if (DateTimeImmutable::getLastErrors() !== false) self::fail('expiresAt', 'Das Ablaufdatum ist ungültig.');
        return $date->setTimezone(new DateTimeZone('UTC'));
    }
    private static function fail(string $field, string $message): never { throw new ApiException(422, 'invalid_api_token', $message, [$field => $message]); }
}
