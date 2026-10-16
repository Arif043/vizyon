<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Vizyon\Shared\Http\ApiException;

/** Server-side scalar validation; empty drafts are not automatically published. */
final class ElementValue
{
    /** Validates scalar values, retaining numbers as JSON numbers and dates as ISO strings. */
    public static function scalar(array $definition, mixed $value, string $path): mixed
    {
        if ($value === null || $value === '') return null;
        $rules = $definition['validation'] ?? [];
        return match ($definition['type']) {
            'text' => self::text($value, $definition, $path),
            'number' => self::number($value, $rules, $path),
            'date' => self::date($value, $rules, $path),
            'link' => self::link($value, $rules, $path),
            default => self::fail($path, 'Dieser Elementtyp unterstützt keinen einfachen Eingabewert.'),
        };
    }
    /** Uses the same bounded Unicode/plain-text rules as configured metadata. */
    public static function text(mixed $value, array $definition, string $path): string
    {
        $errors = []; $result = ContentText::value($value, $definition, $path, $errors);
        if ($errors) throw new ApiException(422, 'invalid_section', 'Bitte die markierten Felder korrigieren.', $errors);
        return $result;
    }
    private static function number(mixed $value, array $rules, string $path): int|float
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) self::fail($path, 'Bitte eine gültige Zahl eingeben.');
        if (($rules['integer'] ?? false) && floor($value) != $value) self::fail($path, 'Bitte eine ganze Zahl eingeben.');
        if ((isset($rules['minimum']) && $value < $rules['minimum']) || (isset($rules['maximum']) && $value > $rules['maximum'])) self::fail($path, 'Bitte eine Zahl innerhalb der vorgegebenen Grenzen eingeben.');
        return $value;
    }
    private static function date(mixed $value, array $rules, string $path): string
    {
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) self::fail($path, 'Bitte ein gültiges Datum eingeben.');
        if ((isset($rules['minimum']) && $value < $rules['minimum']) || (isset($rules['maximum']) && $value > $rules['maximum'])) self::fail($path, 'Das Datum liegt außerhalb des erlaubten Zeitraums.');
        return $value;
    }
    private static function link(mixed $value, array $rules, string $path): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['url', 'label'])) self::fail($path, 'Bitte Adresse und Beschriftung eingeben.');
        $url = $value['url'] ?? null;
        if (!is_string($url) || strlen($url) > 2048 || preg_match('/[<>\\\\\p{C}]/u', $url)) self::fail($path . '.url', 'Bitte eine gültige Link-Adresse eingeben.');
        $decoded = rawurldecode($url);
        if (preg_match('/[\\\\\p{C}]/u', $decoded)) self::fail($path . '.url', 'Diese Link-Adresse ist nicht erlaubt.');
        if (str_starts_with($url, '/')) {
            if (($rules['allowRelative'] ?? true) === false || str_starts_with($decoded, '//') || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|[?#]|$)~', $decoded)) self::fail($path . '.url', 'Dieser interne Pfad ist nicht erlaubt.');
        } else {
            $parts = parse_url($url);
            $scheme = strtolower($parts['scheme'] ?? '');
            if (!$parts || !in_array($scheme, $rules['schemes'] ?? ['https', 'http', 'mailto', 'tel'], true)
                || isset($parts['user']) || isset($parts['pass']) || (in_array($scheme, ['http', 'https'], true) && !filter_var($url, FILTER_VALIDATE_URL))) self::fail($path . '.url', 'Bitte eine erlaubte vollständige Link-Adresse eingeben.');
        }
        return ['url' => $url, 'label' => self::text($value['label'] ?? '', [], $path . '.label')];
    }
    /** Reports a safe, field-addressable validation error. */
    public static function fail(string $path, string $message): never
    {
        throw new ApiException(422, 'invalid_section', 'Bitte die markierten Felder korrigieren. Es wurde nichts gespeichert.', [$path => $message]);
    }
}
