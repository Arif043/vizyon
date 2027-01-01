<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates the operator's values for a download offer; all texts are plain text. */
final class OfferInput
{
    private const LIMITS = ['title' => [1, 120], 'description' => [0, 1000], 'consentText' => [0, 1000], 'newsletterText' => [0, 500]];
    /** Reach tags per offer: at most this many names of at most TAG_LENGTH characters. */
    public const TAGS = 5;
    public const TAG_LENGTH = 50;

    /** Returns clean values or throws 422 with one message per field. */
    public static function read(mixed $input, array $locales, ?bool $kind = null, bool $application = false, bool $sale = false): array
    {
        if (!is_array($input)) throw new ApiException(422, 'invalid_download', 'Die Angaben konnten nicht gelesen werden.');
        $values = []; $errors = [];
        $values['isApplication'] = $kind === null ? ($input['application'] ?? false) === true : $application;
        $values['isSale'] = $kind === null ? ($input['sale'] ?? false) === true && !$values['isApplication'] : $sale;
        $input = self::kind($input, $kind, $values['isApplication'] || $values['isSale'], $errors);
        $values['newsletterOnly'] = $input['newsletterOnly'];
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
        $values['signUpByButton'] = null; // Older clients do not send it; the stored choice stays.
        if (array_key_exists('signUpByButton', $input)) {
            if (!is_bool($input['signUpByButton'])) $errors['signUpByButton'] = 'Bitte Ja oder Nein wählen.';
            $values['signUpByButton'] = $input['signUpByButton'] === true;
        }
        $values['reachTags'] = array_key_exists('reachTags', $input) ? self::tags($input['reachTags'], $errors, 'reachTags') : null; // Older clients do not send it.
        $values['previewAlt'] = array_key_exists('previewAlt', $input) ? self::text($input['previewAlt'], false, 0, 200, $errors, 'previewAlt') : null;
        $values['removePreview'] = ($input['removePreview'] ?? false) === true;
        $values['page'] = array_key_exists('page', $input) ? OfferPageInput::read($input['page'], $errors) : null; // Older clients do not send it.
        $values['nextStep'] = array_key_exists('nextStep', $input) ? NextStepInput::read($input['nextStep'], $errors) : null; // Older clients do not send it.
        $values['series'] = array_key_exists('series', $input) ? SeriesInput::read($input['series'], $errors) : null;
        $values['welcome'] = array_key_exists('welcome', $input) ? WelcomeInput::read($input['welcome'], $errors) : null;
        $values['hooks'] = array_key_exists('hooks', $input) ? Hooks::read($input['hooks'], 'hooks', $errors) : null;
        $values['hookRandom'] = array_key_exists('hookRandom', $input) ? $input['hookRandom'] === true : null;
        if (array_key_exists('hookRandom', $input) && !is_bool($input['hookRandom'])) $errors['hookRandom'] = 'Bitte Ja oder Nein wählen.';
        self::exchange($values, $errors);
        self::series($values, $errors);
        if ($errors) throw new ApiException(422, 'invalid_download', 'Bitte die markierten Felder prüfen.', $errors);
        return $values;
    }

    /**
     * The kind is chosen when the offer is created (`$stored` is null then) and never changes. A sign-up without a
     * file always asks for the address and the newsletter consent.
     */
    private static function kind(array $input, ?bool $stored, bool $application, array &$errors): array
    {
        if ($application) $input['newsletterOnly'] = true; // No file; the newsletter consent stays optional.
        $wanted = array_key_exists('newsletterOnly', $input) ? $input['newsletterOnly'] === true : ($stored ?? false);
        if ($stored !== null && $wanted !== $stored) $errors['newsletterOnly'] = 'Die Art lässt sich nachträglich nicht ändern.';
        $input['newsletterOnly'] = $stored ?? $wanted;
        return $input['newsletterOnly'] ? [...$input, 'requiresEmail' => true, 'newsletterExchange' => !$application] : $input;
    }

    /** A newsletter exchange needs the e-mail form and the sign-up text visitors agree to. */
    private static function exchange(array $values, array &$errors): void
    {
        if (!$values['newsletterExchange']) {
            if ($values['signUpByButton'] === true) $errors['signUpByButton'] = 'Anmelden per Button gibt es nur beim Newsletter-Tausch.';
            return;
        }
        if (!$values['requiresEmail']) $errors['requiresEmail'] = 'Ein Newsletter-Tausch braucht das E-Mail-Formular.';
        if ($values['newsletterText'] === '' && !isset($errors['newsletterText'])) {
            $errors['newsletterText'] = 'Bitte den Anmeldetext eintragen, z. B. „Ja, ich melde mich zum Newsletter an“' . ($values['newsletterOnly'] ? '.' : ' und erhalte den Ratgeber als Dankeschön.');
        }
    }

    /** A follow-up series needs contacts who can agree to further e-mails: the e-mail form and the newsletter text. */
    private static function series(array $values, array &$errors): void
    {
        if (!($values['series']['enabled'] ?? false) || isset($errors['series.enabled'])) return;
        if (!$values['requiresEmail'] || $values['newsletterText'] === '') {
            $errors['series.enabled'] = 'Die Reihe geht nur an Kontakte, die weiteren E-Mails zugestimmt haben. Bitte „Gegen E-Mail-Adresse“ wählen und die Newsletter-Einwilligung eintragen.';
        }
    }

    /** Returns trimmed, distinct tag names (case-insensitive) or notes an error. @return list<string> */
    public static function tags(mixed $value, array &$errors, string $field): array
    {
        $message = 'Höchstens ' . self::TAGS . ' Tags mit je höchstens ' . self::TAG_LENGTH . ' Zeichen, durch Komma getrennt.';
        if (!is_array($value) || !array_is_list($value)) { $errors[$field] = $message; return []; }
        $tags = [];
        foreach ($value as $name) {
            if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1F\x7F,]/', $name)) { $errors[$field] = $message; return []; }
            $name = trim($name);
            if ($name !== '') $tags[mb_strtolower($name)] ??= $name;
        }
        $tags = array_values($tags);
        foreach ($tags as $name) if (mb_strlen($name) > self::TAG_LENGTH) $errors[$field] = $message;
        if (count($tags) > self::TAGS) $errors[$field] = $message;
        return $tags;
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
