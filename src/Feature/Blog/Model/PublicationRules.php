<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Shared\Http\ApiException;

/** Applies config-defined completeness requirements only at publication time. */
final class PublicationRules
{
    /** Empty drafts remain valid; live posts need text and all required configured values. */
    public static function check(array $definitions, array $values, string $body): void
    {
        $errors = trim($body) === '' ? ['body' => 'Bitte vor der Veröffentlichung einen Beitragstext eingeben.'] : [];
        self::map($definitions, $values, 'elements', $errors);
        if ($errors) throw new ApiException(422, 'blog_incomplete', 'Bitte die Pflichtfelder vor der Veröffentlichung ergänzen.', $errors);
    }
    private static function map(array $definitions, array $values, string $path, array &$errors): void
    {
        foreach ($definitions as $key => $definition) {
            $value = $values[$key] ?? null; $field = $path . '.' . $key;
            $empty = $value === null || $value === [] || (is_string($value) && trim($value) === '')
                || ($definition['type'] === 'link' && trim($value['url'] ?? '') === '');
            if (($definition['required'] ?? false) && $empty) $errors[$field] = 'Dieses Feld ist bei Veröffentlichung erforderlich.';
            if ($definition['type'] === 'image_series' && count($value ?? []) < ($definition['validation']['minItems'] ?? 0)) $errors[$field] = 'Bitte die vorgegebene Mindestanzahl Bilder ergänzen.';
            if ($definition['type'] !== 'container') continue;
            $instances = ($definition['repeatable'] ?? false) ? ($value ?? []) : ($value ? [$value] : []);
            if (count($instances) < ($definition['minInstances'] ?? (($definition['repeatable'] ?? false) ? 0 : 1))) $errors[$field] = 'Bitte die vorgegebene Mindestanzahl Instanzen ergänzen.';
            foreach ($instances as $instance) self::map($definition['elements'], $instance['elements'], $field . '.' . $instance['id'] . '.elements', $errors);
        }
    }
}
