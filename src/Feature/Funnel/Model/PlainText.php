<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** Plain operator text without control characters, up to a length. */
final class PlainText
{
    /** Returns the trimmed text; problems are noted under `$key`. */
    public static function read(mixed $value, bool $multiline, int $maximum, string $key, array &$errors): string
    {
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors[$key] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $maximum) $errors[$key] = "Höchstens {$maximum} Zeichen.";
        return $value;
    }
}
