<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Content\Model\{SectionDefaults, SectionInput};
use Vizyon\Shared\Http\ApiException;

/**
 * The contents of a hook for a funnel template. `heading` and `intro` are fields of the hook; all other values are
 * kept per template page under `content.<pageKey>`, so another template or a changed config deletes nothing.
 */
final class HookContent
{
    /** Values of one hook in the shape of the template; empty ones are null. */
    public static function own(array $hook, string $pageKey, array $template): array
    {
        $values = [];
        foreach ($template['elements'] as $key => $definition) {
            $value = FunnelTemplate::shared($key, $definition) ? ($hook[$key] ?? '') : ($hook['content'][$pageKey][$key] ?? null);
            $values[$key] = self::isEmpty($value) ? null : $value;
        }
        return $values;
    }

    /** What visitors see: the hook's values, missing ones taken from the standard hook. */
    public static function values(array $hook, array $standard, string $pageKey, array $template): array
    {
        $values = self::own($hook, $pageKey, $template);
        $fallback = self::own($standard, $pageKey, $template);
        foreach ($values as $key => $value) $values[$key] = $value ?? $fallback[$key];
        return $values;
    }

    /**
     * Checks the sent contents of one hook like blog elements and returns its new `content`. Values the template
     * does not know stay stored. Problems are noted under "<field>.<element path>". `$media` checks image and video
     * references like SectionMedia::accept(definition, value, path).
     */
    public static function read(array $sent, array $stored, string $pageKey, array $template, string $field, \Closure $media, array &$errors): array
    {
        $definitions = $template['elements']; $input = (array) ($sent['content'][$pageKey] ?? []);
        foreach ($definitions as $key => $definition) {
            if (FunnelTemplate::shared($key, $definition)) $input[$key] = $sent[$key] ?? null;
        }
        $old = array_filter(self::own($stored, $pageKey, $template), static fn (mixed $value): bool => $value !== null);
        $content = $stored['content'] ?? [];
        // What is not sent stays as stored; a hook without any contents gets the empty ones of the template.
        $input = [...SectionDefaults::values($definitions, ($stored['id'] ?? $field) . $pageKey), ...$old, ...$input];
        $accept = static fn (array $definition, mixed $value, string $path): ?array => $media($definition, $value, self::path($field, $path));
        try { $values = (new SectionInput($accept))->values($definitions, array_intersect_key($input, $definitions), $old); }
        catch (ApiException $error) {
            if ($error->status !== 422) throw $error;
            foreach ($error->fields as $path => $message) $errors[self::path($field, $path)] = $message;
            return $content;
        }
        $kept = array_diff_key($content[$pageKey] ?? [], $definitions);
        $own = array_filter($values, static fn (string $key): bool => !FunnelTemplate::shared($key, $definitions[$key]), ARRAY_FILTER_USE_KEY);
        return [...$content, $pageKey => [...$kept, ...$own]];
    }

    /** True for a value that shows nothing: no text, no link address, no entry. */
    public static function isEmpty(mixed $value): bool
    {
        if ($value === null) return true;
        if (is_string($value)) return trim($value) === '';
        if (!is_array($value)) return false;
        if (array_key_exists('url', $value)) return trim((string) $value['url']) === '';
        if (isset($value['elements'])) return array_filter($value['elements'], static fn (mixed $item): bool => !self::isEmpty($item)) === [];
        return $value === [];
    }

    /** Element paths ("elements.image") become paths below the hook; full paths stay as they are. */
    private static function path(string $field, string $path): string
    {
        return str_starts_with($path, $field . '.') ? $path : $field . '.' . preg_replace('/\Aelements\./', '', $path);
    }
}
