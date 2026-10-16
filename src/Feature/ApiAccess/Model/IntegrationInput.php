<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates the small external contract without accepting internal versions or permissions. */
final class IntegrationInput
{
    /** Validates creation fields; domain services validate content and configured elements. */
    public static function post(mixed $input): array
    {
        $input = self::body($input, ['pageKey', 'locale', 'body', 'bodyDelta', 'elements']);
        self::pageKey($input['pageKey'] ?? null);
        self::locale($input['locale'] ?? null);
        if ((!array_key_exists('body', $input) && !isset($input['bodyDelta'])) || !is_array($input['elements'] ?? [])) self::invalid();
        return $input;
    }

    /** Accepts an empty publication request, never caller-supplied internal state or content. */
    public static function publication(mixed $input): void
    {
        if ($input !== null && $input !== []) self::invalid();
    }

    /** Defaults authorship to the integration owner and generates a retry key if omitted. */
    public static function comment(mixed $input, string $author): array
    {
        $input = self::body($input, ['authorName', 'body', 'requestId']);
        return [...$input, 'authorName' => $input['authorName'] ?? $author, 'requestId' => $input['requestId'] ?? bin2hex(random_bytes(16))];
    }

    /** Reads bounded listing parameters, using the same title-search semantics as the CMS. */
    public static function listing(array $input): array
    {
        $offset = $input['offset'] ?? '0'; $search = $input['q'] ?? '';
        if (!is_string($offset) || !preg_match('/\A\d{1,7}\z/', $offset)
            || !is_string($search) || strlen($search) > 800 || !preg_match('/\A[^\p{C}]{0,200}\z/u', $search)) self::invalid();
        return ['offset' => (int) $offset, 'q' => trim($search)];
    }

    /** Limits explicit language selection; omitted locales use the configured default. */
    public static function locale(mixed $locale): ?string
    {
        if ($locale !== null && (!is_string($locale) || !preg_match('/\A[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})*\z/', $locale) || strlen($locale) > 12)) self::invalid();
        return $locale;
    }

    /** Requires a stable config identifier rather than a display label or URL. */
    public static function pageKey(mixed $key): string
    {
        if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key)) self::invalid();
        return $key;
    }

    /** Validates the existing moderation status filter without exposing arbitrary query fields. */
    public static function status(mixed $status): ?string
    {
        if ($status !== null && !in_array($status, ['pending', 'approved', 'hidden'], true)) self::invalid();
        return $status;
    }

    private static function body(mixed $input, array $allowed): array
    {
        if (!is_array($input) || array_diff(array_keys($input), $allowed)) self::invalid();
        return $input;
    }
    private static function invalid(): never
    {
        throw new ApiException(422, 'invalid_integration_input', 'Bitte die API-Felder, Suchparameter und Inhaltssprache prüfen.');
    }
}
