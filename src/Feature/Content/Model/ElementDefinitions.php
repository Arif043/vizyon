<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use RuntimeException;

/** Validates and bounds the section definitions consumed by the form renderer. */
final class ElementDefinitions
{
    private const TYPES = ['text', 'number', 'date', 'image', 'video', 'image_series', 'link', 'container'];

    /** Returns recursively sorted definitions, never executable expressions or template paths. */
    public static function map(array $definitions, int $depth = 0): array
    {
        if ($depth > 12 || count($definitions) > 500) throw new RuntimeException('Element limit exceeded.');
        $orders = [];
        foreach ($definitions as $key => &$definition) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key) || !is_array($definition)) self::fail();
            self::common($definition);
            if (isset($orders[$definition['order']])) self::fail();
            $orders[$definition['order']] = true;
            if ($definition['type'] === 'container') self::container($definition, $depth);
            else self::scalar($definition);
        }
        unset($definition);
        uasort($definitions, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        if (self::cost($definitions) > 500) self::fail();
        return $definitions;
    }

    private static function common(array $definition): void
    {
        if (!in_array($definition['type'] ?? null, self::TYPES, true) || !is_string($definition['label'] ?? null)
            || !preg_match('/\A.{1,200}\z/us', $definition['label']) || trim($definition['label']) === ''
            || !is_int($definition['order'] ?? null) || $definition['order'] < 0
            || !is_string($definition['help'] ?? '') || strlen($definition['help'] ?? '') > 4000) self::fail();
        foreach (['required', 'multiline', 'decorative', 'repeatable', 'allowAdd', 'allowDelete', 'sortable'] as $flag) {
            if (isset($definition[$flag]) && !is_bool($definition[$flag])) self::fail();
        }
        if (array_diff(array_keys($definition), ['type', 'label', 'order', 'help', 'required', 'validation', 'multiline', 'decorative',
            'elements', 'instanceLabel', 'repeatable', 'allowAdd', 'allowDelete', 'sortable', 'minInstances', 'maxInstances', 'initialInstances'])) self::fail();
    }

    private static function container(array &$definition, int $depth): void
    {
        if (!is_array($definition['elements'] ?? null) || isset($definition['validation'])) self::fail();
        $definition['elements'] = self::map($definition['elements'], $depth + 1);
        $repeatable = $definition['repeatable'] ?? false;
        $minimum = $definition['minInstances'] ?? ($repeatable ? 0 : 1);
        $maximum = $definition['maxInstances'] ?? ($repeatable ? 100 : 1);
        $initial = $definition['initialInstances'] ?? [];
        if (!is_int($minimum) || !is_int($maximum) || $minimum < 0 || $maximum < 1 || $maximum > 100 || $minimum > $maximum
            || !is_array($initial) || !array_is_list($initial) || count($initial) > $maximum) self::fail();
        foreach ($initial as $key) if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key)) self::fail();
        if (count(array_unique($initial)) !== count($initial)) self::fail();
        if (!$repeatable && ($initial !== [] || $minimum !== 1 || $maximum !== 1 || ($definition['allowAdd'] ?? false)
            || ($definition['allowDelete'] ?? false) || ($definition['sortable'] ?? false))) self::fail();
        if (isset($definition['instanceLabel']) && (!is_string($definition['instanceLabel']) || trim($definition['instanceLabel']) === '')) self::fail();
    }

    private static function scalar(array $definition): void
    {
        if (array_intersect(array_keys($definition), ['elements', 'instanceLabel', 'repeatable', 'allowAdd', 'allowDelete', 'sortable', 'minInstances', 'maxInstances', 'initialInstances'])) self::fail();
        $type = $definition['type']; $rules = $definition['validation'] ?? [];
        if (!is_array($rules) || ($type !== 'text' && isset($definition['multiline']))
            || (!in_array($type, ['image', 'image_series'], true) && isset($definition['decorative']))) self::fail();
        $allowed = match ($type) {
            'text' => ['minLength', 'maxLength', 'allowedValues', 'format'], 'number' => ['minimum', 'maximum', 'integer'],
            'date' => ['minimum', 'maximum'], 'image' => ['maxBytes', 'maxWidth', 'maxHeight'],
            'video' => ['maxBytes', 'maxDuration'], 'image_series' => ['minItems', 'maxItems'], 'link' => ['schemes', 'allowRelative'],
            default => self::fail(),
        };
        if (array_diff(array_keys($rules), $allowed)) self::fail();
        if ($type === 'text') ContentText::definition($definition);
        self::rules($type, $rules);
    }

    private static function rules(string $type, array $rules): void
    {
        foreach ($rules as $key => $value) {
            if (in_array($key, ['integer', 'allowRelative'], true) && !is_bool($value)) self::fail();
            if (in_array($key, ['maxBytes', 'maxWidth', 'maxHeight', 'minItems', 'maxItems'], true)
                && (!is_int($value) || $value < (str_starts_with($key, 'max') && $key !== 'maxItems' ? 1 : 0))) self::fail();
            if (($key === 'maxDuration' || ($type === 'number' && in_array($key, ['minimum', 'maximum'], true)))
                && ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || ($key === 'maxDuration' && $value <= 0))) self::fail();
            if ($type === 'date' && !self::date($value)) self::fail();
        }
        if (isset($rules['minimum'], $rules['maximum']) && $rules['minimum'] > $rules['maximum']) self::fail();
        if (($rules['minItems'] ?? 0) > ($rules['maxItems'] ?? 100) || ($rules['maxItems'] ?? 100) > 100) self::fail();
        if (isset($rules['maxBytes']) && $rules['maxBytes'] > ($type === 'video' ? 104857600 : 20971520)) self::fail();
        if (isset($rules['schemes'])) {
            if (!is_array($rules['schemes']) || !array_is_list($rules['schemes']) || $rules['schemes'] === []) self::fail();
            foreach ($rules['schemes'] as $scheme) if (!in_array($scheme, ['https', 'http', 'mailto', 'tel'], true)) self::fail();
        }
    }

    private static function date(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)) return false;
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function cost(array $definitions): int
    {
        $cost = count($definitions);
        foreach ($definitions as $definition) {
            if ($definition['type'] !== 'container') continue;
            $count = ($definition['repeatable'] ?? false) ? count($definition['initialInstances'] ?? []) : 1;
            $cost += $count * (1 + self::cost($definition['elements']));
        }
        return $cost;
    }

    private static function fail(): never { throw new RuntimeException('Invalid element definition.'); }
}
