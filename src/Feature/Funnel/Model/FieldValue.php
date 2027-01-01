<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** Whether a field value shows anything. */
final class FieldValue
{
    /** True for a value that shows nothing: no text, no link address, no file, no entry. */
    public static function isEmpty(mixed $value): bool
    {
        if ($value === null) return true;
        if (is_string($value)) return trim($value) === '';
        if (!is_array($value)) return false;
        if (array_key_exists('url', $value)) return trim((string) $value['url']) === '';
        if (isset($value['elements'])) return array_filter($value['elements'], static fn (mixed $item): bool => !self::isEmpty($item)) === [];
        return $value === [];
    }
}
