<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates configured title and SEO text fields without interpreting executable expressions. */
final class ContentText
{
    public const MAX_LENGTH = 500000;

    /** Validates text definitions used by the first page-detail editor. */
    public static function definition(array $definition): void
    {
        $rules = $definition['validation'] ?? [];
        if (($definition['type'] ?? null) !== 'text' || !is_string($definition['label'] ?? null)
            || !preg_match('/\A.{1,200}\z/us', $definition['label']) || trim($definition['label']) === '' || !is_array($rules)
            || !is_bool($definition['multiline'] ?? false) || !is_string($definition['help'] ?? '')
            || array_diff(array_keys($rules), ['minLength', 'maxLength', 'format', 'allowedValues'])) self::config();
        foreach (['minLength' => 0, 'maxLength' => 10000] as $key => $default) {
            $value = $rules[$key] ?? $default;
            if (!is_int($value) || $value < 0 || $value > self::MAX_LENGTH) self::config();
        }
        if (($rules['minLength'] ?? 0) > ($rules['maxLength'] ?? 10000)
            || !in_array($rules['format'] ?? 'plain', ['plain', 'email', 'phone', 'color', 'download'], true)) self::config();
        if (isset($rules['allowedValues']) && (!is_array($rules['allowedValues']) || !array_is_list($rules['allowedValues'])
            || $rules['allowedValues'] === [] || count($rules['allowedValues']) > 100)) self::config();
        foreach ($rules['allowedValues'] ?? [] as $value) if (!is_string($value)) self::config();
    }

    /** Allows empty drafts; nonempty text must satisfy the configured constraints. */
    public static function value(mixed $value, array $definition, string $path, array &$errors): string
    {
        if (!is_string($value) || !preg_match('//u', $value)) { $errors[$path] = 'Bitte gültigen Text eingeben.'; return ''; }
        $rules = $definition['validation'] ?? [];
        $text = trim($value);
        $pattern = ($definition['multiline'] ?? false) ? '/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[<>\p{C}]/u';
        $length = preg_match_all('/./us', $text);
        if (preg_match($pattern, $text)) $errors[$path] = 'Bitte Klartext ohne HTML oder unzulässige Steuerzeichen eingeben.';
        if ($length > ($rules['maxLength'] ?? 10000)) $errors[$path] = 'Maximal ' . ($rules['maxLength'] ?? 10000) . ' Zeichen erlaubt.';
        if ($text !== '' && $length < ($rules['minLength'] ?? 0)) $errors[$path] = 'Mindestens ' . $rules['minLength'] . ' Zeichen erforderlich.';
        if ($text !== '' && isset($rules['allowedValues']) && !in_array($text, $rules['allowedValues'], true)) $errors[$path] = 'Bitte einen angebotenen Wert auswählen.';
        self::format($text, $rules['format'] ?? 'plain', $path, $errors);
        return $text;
    }

    private static function format(string $text, string $format, string $path, array &$errors): void
    {
        if ($text === '') return;
        $valid = match ($format) {
            'email' => filter_var($text, FILTER_VALIDATE_EMAIL) !== false,
            'phone' => preg_match('~\A\+?[0-9 ()/\-]*[0-9][0-9 ()/\-]*\z~', $text),
            'color' => preg_match('/\A#[0-9a-fA-F]{6}\z/', $text),
            'download' => preg_match('/\A[a-f0-9]{32}(:[a-f0-9]{8})?\z/', $text), default => true, // The ID of a download offer, optionally with a hook; the editor offers a list.
        };
        if (!$valid) $errors[$path] = $format === 'download' ? 'Bitte eine Datei aus der Liste wählen.' : 'Bitte einen gültigen Wert im Format ' . $format . ' eingeben.';
    }

    private static function config(): never
    {
        throw new ApiException(503, 'content_config_invalid', 'Die Textdefinition in config/cms.json ist ungültig. Bitte die Konfiguration prüfen.');
    }
}
