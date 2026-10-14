<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

/** Reproducible initial container identities without database writes on GET. */
final class SectionDefaults
{
    /** Builds empty typed values for a stable page/locale/section namespace. */
    public static function values(array $definitions, string $namespace): array
    {
        $values = [];
        foreach ($definitions as $key => $definition) {
            $path = $namespace . '.' . $key;
            $values[$key] = match ($definition['type']) {
                'image_series' => [], 'container' => self::container($definition, $path), default => null,
            };
        }
        return $values;
    }
    private static function container(array $definition, string $path): array
    {
        $instance = static fn (string $seed): array => ['id' => substr(hash('sha256', $path . '.' . $seed), 0, 32),
            'elements' => self::values($definition['elements'], $path . '.' . $seed)];
        return ($definition['repeatable'] ?? false) ? array_map($instance, $definition['initialInstances'] ?? []) : $instance('single');
    }
    /** Collects only canonical media references from validated values. */
    public static function mediaIds(array $values): array
    {
        $ids = [];
        foreach ($values as $key => $value) {
            if ($key === 'mediaId' && is_string($value)) $ids[$value] = $value;
            elseif (is_array($value)) $ids += self::mediaIds($value);
        }
        return $ids;
    }
}
