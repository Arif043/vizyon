<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

/**
 * Finds stored element values whose definition was removed from config/cms.json, also inside containers. Values that
 * still reference media are kept and reported instead, so no media file loses its last reference unnoticed.
 */
final class StoredElements
{
    /** @var list<string> */
    private array $removed = [];
    /** @var list<string> */
    private array $kept = [];

    /** Returns the values without removed elements; removed() and kept() name what was found. */
    public function prune(array $definitions, array $values, string $path): array
    {
        foreach ($values as $key => $value) {
            $definition = $definitions[$key] ?? null;
            if ($definition === null) {
                if (SectionDefaults::mediaIds([$key => $value]) !== []) { $this->kept[] = "$path.$key"; continue; }
                $this->removed[] = "$path.$key"; unset($values[$key]); continue;
            }
            if (($definition['type'] ?? null) === 'container' && is_array($value)) $values[$key] = $this->container($definition, $value, "$path.$key");
        }
        return $values;
    }
    /** @return list<string> paths of removed values */
    public function removed(): array { return $this->removed; }
    /** @return list<string> paths of values kept because they reference media */
    public function kept(): array { return $this->kept; }

    private function container(array $definition, array $value, string $path): array
    {
        if (!($definition['repeatable'] ?? false)) return $this->instance($definition, $value, $path);
        foreach ($value as $index => $instance) if (is_array($instance)) $value[$index] = $this->instance($definition, $instance, "$path.$index");
        return $value;
    }
    private function instance(array $definition, array $instance, string $path): array
    {
        if (is_array($instance['elements'] ?? null)) $instance['elements'] = $this->prune($definition['elements'] ?? [], $instance['elements'], $path);
        return $instance;
    }
}
