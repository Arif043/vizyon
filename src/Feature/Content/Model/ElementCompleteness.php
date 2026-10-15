<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

/** Shared completeness rules for immediately saved general content and published documents. */
final class ElementCompleteness
{
    /** Returns addressable missing-value and minimum-instance errors without mutating content. */
    public static function errors(array $definitions, array $values, string $message = 'Dieses Feld ist erforderlich.'): array
    {
        $errors = []; self::map($definitions, $values, 'elements', $message, $errors); return $errors;
    }
    private static function map(array $definitions, array $values, string $path, string $message, array &$errors): void
    {
        foreach ($definitions as $key => $definition) {
            $value = $values[$key] ?? null; $field = $path . '.' . $key;
            $empty = $value === null || $value === [] || (is_string($value) && trim($value) === '')
                || ($definition['type'] === 'link' && trim($value['url'] ?? '') === '');
            if (($definition['required'] ?? false) && $empty) $errors[$field] = $message;
            if ($definition['type'] === 'image_series' && count($value ?? []) < ($definition['validation']['minItems'] ?? 0)) $errors[$field] = 'Bitte die vorgegebene Mindestanzahl Bilder ergänzen.';
            if ($definition['type'] !== 'container') continue;
            $instances = ($definition['repeatable'] ?? false) ? ($value ?? []) : ($value ? [$value] : []);
            if (count($instances) < ($definition['minInstances'] ?? (($definition['repeatable'] ?? false) ? 0 : 1))) $errors[$field] = 'Bitte die vorgegebene Mindestanzahl Instanzen ergänzen.';
            foreach ($instances as $instance) self::map($definition['elements'], $instance['elements'], $field . '.' . $instance['id'] . '.elements', $message, $errors);
        }
    }
}
