<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

/**
 * Compares documents stored in JSON columns. MySQL normalizes object key order, so a document
 * read back may differ in order only; lists keep their order, values are compared strictly.
 */
final class JsonDocument
{
    /** True when both values hold the same data, ignoring the key order of objects. */
    public static function same(mixed $left, mixed $right): bool
    {
        return self::canonical($left) === self::canonical($right);
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        $value = array_map(self::canonical(...), $value);
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        return $value;
    }
}
