<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates the operator's values for a download offer; all texts are plain text. */
final class OfferInput
{
    private const LIMITS = ['title' => [1, 120], 'description' => [0, 1000], 'consentText' => [0, 1000], 'newsletterText' => [0, 500]];

    /** Returns clean values or throws 422 with one message per field. */
    public static function read(mixed $input, array $locales): array
    {
        if (!is_array($input)) throw new ApiException(422, 'invalid_download', 'Die Angaben konnten nicht gelesen werden.');
        $values = []; $errors = [];
        foreach (self::LIMITS as $field => [$minimum, $maximum]) {
            $values[$field] = self::text($input[$field] ?? '', $field !== 'title', $minimum, $maximum, $errors, $field);
        }
        foreach (['requiresEmail', 'published', 'newsletterExchange'] as $flag) {
            $optional = $flag === 'newsletterExchange' && !array_key_exists($flag, $input); // Older clients do not send it.
            if (!$optional && !is_bool($input[$flag] ?? null)) $errors[$flag] = 'Bitte Ja oder Nein wählen.';
            $values[$flag] = ($input[$flag] ?? false) === true;
        }
        $values['locale'] = $input['locale'] ?? null;
        if (!in_array($values['locale'], $locales, true)) $errors['locale'] = 'Bitte eine Sprache der Website wählen.';
        if ($values['requiresEmail'] && $values['consentText'] === '' && !isset($errors['consentText'])) {
            $errors['consentText'] = 'Bitte einen Datenschutzhinweis eintragen. Er steht über dem Absende-Button.';
        }
        self::exchange($values, $errors);
        if ($errors) throw new ApiException(422, 'invalid_download', 'Bitte die markierten Felder prüfen.', $errors);
        return $values;
    }

    /** A newsletter exchange needs the e-mail form and the sign-up text visitors agree to. */
    private static function exchange(array $values, array &$errors): void
    {
        if (!$values['newsletterExchange']) return;
        if (!$values['requiresEmail']) $errors['requiresEmail'] = 'Ein Newsletter-Tausch braucht das E-Mail-Formular.';
        if ($values['newsletterText'] === '' && !isset($errors['newsletterText'])) {
            $errors['newsletterText'] = 'Bitte den Anmeldetext eintragen, z. B. „Ja, ich melde mich zum Newsletter an und erhalte den Ratgeber als Dankeschön.“';
        }
    }

    /** Returns the client's version, or 0 for a new offer. */
    public static function version(mixed $input): int
    {
        return is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : 0;
    }

    private static function text(mixed $value, bool $multiline, int $minimum, int $maximum, array &$errors, string $field): string
    {
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors[$field] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value)); $length = mb_strlen($value);
        if ($length < $minimum) $errors[$field] = 'Bitte ausfüllen.';
        if ($length > $maximum) $errors[$field] = "Höchstens {$maximum} Zeichen.";
        return $value;
    }
}
