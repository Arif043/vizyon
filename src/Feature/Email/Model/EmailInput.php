<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Model;

use Vizyon\Feature\Funnel\Model\LinkTarget;
use Vizyon\Shared\Http\ApiException;

/** Validates a reusable e-mail. `{title}` stands for the offer's title, `{link}` for the address of the action link. */
final class EmailInput
{
    public const NAME = 120;
    public const SUBJECT = 200;
    public const BODY = 5000;

    /** Returns clean values or throws 422 with one message per field. */
    public static function read(mixed $input): array
    {
        $input = is_array($input) ? $input : []; $errors = [];
        $values = ['subject' => self::text($input['subject'] ?? '', false, self::SUBJECT, 'subject', $errors),
            'body' => self::text($input['body'] ?? '', true, self::BODY, 'body', $errors),
            'name' => self::text($input['name'] ?? '', false, self::NAME, 'name', $errors, true), 'link' => ''];
        if ($values['name'] === '') $values['name'] = mb_substr($values['subject'], 0, self::NAME);
        $link = $input['link'] ?? '';
        if (is_string($link) && trim($link) !== '') {
            $values['link'] = LinkTarget::read($link);
            if ($values['link'] === '') $errors['link'] = 'Bitte einen Pfad wie /termin oder eine Adresse mit https:// eingeben.';
        }
        if (str_contains($values['body'], '{link}') && $values['link'] === '' && !isset($errors['link'])) $errors['link'] = 'Der Text nutzt {link}, aber es ist kein Link-Ziel eingetragen.';
        if ($errors !== []) throw new ApiException(422, 'invalid_email', 'Bitte die markierten Felder prüfen.', $errors);
        return $values;
    }

    private static function text(mixed $value, bool $multiline, int $maximum, string $field, array &$errors, bool $optional = false): string
    {
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors[$field] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if ($value === '' && !$optional) $errors[$field] = 'Bitte ausfüllen.';
        elseif (mb_strlen($value) > $maximum) $errors[$field] = "Höchstens {$maximum} Zeichen.";
        elseif (preg_match('/\{(?!(?:title|link)\})[a-zA-Z]+\}/', $value)) $errors[$field] = 'Unbekannter Platzhalter. Es gibt {title} und {link}.';
        return $value;
    }
}
